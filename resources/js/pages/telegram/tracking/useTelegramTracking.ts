import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from '@/composables/useI18n';
import { ApiError, apiRequestOrThrow } from '@/lib/api';
import type { RequestOptions } from '@/lib/api';
import * as trackingRoutes from '@/routes/telegram/tracking';
import { submitTrackingOperation } from './submitTrackingOperation';
import type {
    TrackingAction,
    TrackingForm,
    TrackingList,
    TrackingMessage,
    TrackingTask,
} from './types';

const REFRESH_MS = 60_000;

export const useTelegramTracking = () => {
    const { t, locale } = useI18n();
    const list = ref<TrackingList | null>(null);
    const page = ref(1);
    const selected = ref<TrackingTask | null>(null);
    const messages = ref<TrackingMessage[]>([]);
    const messagePage = ref(1);
    const hasMoreMessages = ref(false);
    const busy = ref(false);
    const error = ref('');
    const notice = ref('');
    const validatedGroups = ref<string[]>([]);
    const form = ref<TrackingForm>({
        name: '',
        groups: '',
        mode: 'keyword',
        query: '',
        notify_bot: false,
    });
    const controller = new AbortController();
    let timer: ReturnType<typeof setInterval> | undefined;

    const request = <T>(url: string, options: RequestOptions = {}) =>
        apiRequestOrThrow<T>(url, {
            ...options,
            query: { ...options.query, locale: locale.value },
            headers: {
                ...(options.method === 'POST'
                    ? { Prefer: 'respond-async' }
                    : {}),
                'X-CSRF-TOKEN':
                    document.querySelector<HTMLMetaElement>(
                        'meta[name="csrf-token"]'
                    )?.content ?? '',
            },
            signal: options.signal ?? controller.signal,
            retry: options.retry ?? { attempts: 0 },
        });

    const perform = async <T>(operation: () => Promise<T>) => {
        if (busy.value) {
            return;
        }

        busy.value = true;
        error.value = '';
        notice.value = '';

        try {
            return await operation();
        } catch (exception) {
            if (!controller.signal.aborted) {
                error.value =
                    exception instanceof ApiError
                        ? Object.values(exception.errors ?? {})
                              .flat()
                              .join(' ') || exception.message
                        : t('telegramTracking.error');
            }
        } finally {
            busy.value = false;
        }
    };

    const clearSelection = () => {
        selected.value = null;
        messages.value = [];
        messagePage.value = 1;
        hasMoreMessages.value = false;
    };

    const loadMessages = async (task: TrackingTask, nextPage = 1) => {
        const result = await request<{
            items: TrackingMessage[];
            has_more: boolean;
        }>(trackingRoutes.messages.url(task.id), { query: { page: nextPage } });
        selected.value = task;
        messages.value = result.items;
        messagePage.value = nextPage;
        hasMoreMessages.value = result.has_more;
    };

    const load = async (nextPage = page.value) => {
        list.value = await request<TrackingList>(trackingRoutes.index.url(), {
            query: { page: nextPage },
        });
        page.value = nextPage;

        if (selected.value) {
            const updated = list.value.items.find(
                (task) => task.id === selected.value?.id
            );

            if (updated) {
                selected.value = updated;
                await loadMessages(updated, messagePage.value);
            } else {
                clearSelection();
            }
        }
    };

    const groupLines = computed(() =>
        form.value.groups
            .split(/\r\n?|\n/)
            .map((value) => value.trim())
            .filter(Boolean)
    );
    const groupsError = computed(() =>
        groupLines.value.some((value) => /\s/u.test(value))
            ? t('telegramTracking.groupsOnePerLine')
            : ''
    );
    const groups = () => {
        if (groupsError.value) {
            throw new ApiError({ ok: false, message: groupsError.value });
        }

        return groupLines.value;
    };
    const validateGroups = () =>
        perform(async () => {
            const input = form.value.groups;
            validatedGroups.value = [];
            const result = await submitTrackingOperation<{
                groups: { title: string }[];
            }>(
                request,
                trackingRoutes.validate.url(),
                { groups: groups() },
                controller.signal,
                t('telegramTracking.validationTimeout')
            );

            if (form.value.groups === input) {
                validatedGroups.value = result.groups.map(
                    (group) => group.title
                );
            }
        });
    const create = () =>
        perform(async () => {
            const created = await submitTrackingOperation<{ id: number }>(
                request,
                trackingRoutes.store.url(),
                { ...form.value, groups: groups() },
                controller.signal,
                t('telegramTracking.validationTimeout')
            );
            notice.value = t('telegramTracking.created');
            form.value.name = '';
            form.value.groups = '';
            form.value.query = '';
            await load(1);
            const task = list.value?.items.find(
                (item) => item.id === created.id
            );

            if (task) {
                await loadMessages(task);
            }

            return created.id;
        });
    const change = (task: TrackingTask, action: TrackingAction) =>
        perform(async () => {
            await request(trackingRoutes.change.url(task.id), {
                method: 'PATCH',
                body: { action, notify_bot: !task.notify_bot },
            });
            await load();
        });
    const show = (task: TrackingTask, nextPage = 1) =>
        perform(() => loadMessages(task, nextPage));
    const refresh = (nextPage = page.value) => perform(() => load(nextPage));

    watch(
        () => form.value.groups,
        () => {
            validatedGroups.value = [];
        }
    );
    onMounted(() => {
        void refresh();
        timer = setInterval(() => {
            if (!document.hidden) {
                void refresh();
            }
        }, REFRESH_MS);
    });
    onBeforeUnmount(() => {
        controller.abort();
        clearInterval(timer);
    });

    return {
        list,
        page,
        selected,
        messages,
        messagePage,
        hasMoreMessages,
        busy,
        error,
        notice,
        form,
        groupsError,
        validatedGroups,
        validateGroups,
        create,
        change,
        show,
        refresh,
        clearSelection,
    };
};
