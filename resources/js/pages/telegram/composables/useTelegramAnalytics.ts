import { computed, reactive, ref } from 'vue';
import type { Translate } from '@/composables/useI18n';
import { apiRequest, resolveClientErrorMessage } from '@/lib/api';
import { getDocumentLocale } from '@/lib/locale';
import { report, summary } from '@/routes/telegram/analytics';
import { customRangeError, shiftDate } from '../date-range';
import type { TelegramAnalyticsSummary, TelegramPageProps } from '../types';

export type ScorePriority = TelegramAnalyticsSummary['score']['priority'];

export const scorePriorityLabel = (t: Translate, priority: ScorePriority) => {
    const key = `telegram.analytics.priority.${priority}`;
    const label = t(key);

    return label === key ? priority : label;
};

export type TelegramAnalyticsForm = {
    chatUsername: string;
    keyword: string;
    periodDays: number;
    dateFrom: string;
    dateTo: string;
    scorePriority: ScorePriority;
};

const extractYmdFromIso = (value: string | null | undefined): string | null => {
    if (!value) {
        return null;
    }

    const match = /^(\d{4}-\d{2}-\d{2})/.exec(value);

    return match ? match[1] : null;
};

export const useTelegramAnalytics = (
    t: Translate,
    limits: TelegramPageProps['analyticsLimits'],
    customRangeMaxDays: () => number
) => {
    const form = reactive<TelegramAnalyticsForm>({
        chatUsername: '',
        keyword: '',
        periodDays: limits.defaultPeriodDays,
        dateFrom: '',
        dateTo: '',
        scorePriority: limits.defaultScorePriority,
    });

    const loading = ref(false);
    const error = ref<string | null>(null);
    const payload = ref<TelegramAnalyticsSummary | null>(null);
    const previousPayload = ref<TelegramAnalyticsSummary | null>(null);

    const { minPeriodDays, maxPeriodDays } = limits;
    // Saved queries can have a valid period that isn't one of the shortcuts.
    const periods = computed(() =>
        [...new Set([...limits.periodDays, form.periodDays])].sort(
            (a, b) => a - b
        )
    );

    const periodLabel = computed(() => {
        if (form.dateFrom && form.dateTo) {
            return `${form.dateFrom} -> ${form.dateTo}`;
        }

        const key = `telegram.analytics.periods.${form.periodDays}`;
        const label = t(key);

        return label === key
            ? new Intl.NumberFormat(getDocumentLocale(), {
                  style: 'unit',
                  unit: 'day',
                  unitDisplay: 'long',
              }).format(form.periodDays)
            : label;
    });

    const normalizedChatUsername = () =>
        form.chatUsername.trim().replace(/^@+/, '');
    const normalizedKeyword = () => form.keyword.trim();
    const dateLimits = computed(() => {
        const maxOffset = customRangeMaxDays() - 1;

        return {
            fromMin: form.dateTo ? shiftDate(form.dateTo, -maxOffset) : null,
            fromMax: form.dateTo || null,
            toMin: form.dateFrom || null,
            toMax: form.dateFrom ? shiftDate(form.dateFrom, maxOffset) : null,
        };
    });

    const buildQuery = (snapshot?: TelegramAnalyticsSummary | null) => {
        let { dateFrom, dateTo } = form;
        const snapshotFrom = extractYmdFromIso(snapshot?.range.dateFrom);
        const snapshotTo = extractYmdFromIso(snapshot?.range.dateTo);

        // An allowed preset can be longer than the limit for custom date ranges.
        const usePreset =
            snapshot && snapshot.range.periodDays > customRangeMaxDays();

        if (snapshotFrom && snapshotTo) {
            dateFrom = snapshotFrom;
            dateTo = snapshotTo;
        }

        const keyword = snapshot
            ? snapshot.range.keyword?.trim()
            : normalizedKeyword();

        return {
            chatUsername:
                snapshot?.range.chatUsername ?? normalizedChatUsername(),
            scorePriority: snapshot?.score.priority ?? form.scorePriority,
            locale: getDocumentLocale(),
            keyword: keyword || undefined,
            ...(!usePreset && (dateFrom || dateTo)
                ? { dateFrom, dateTo }
                : {
                      periodDays: snapshot?.range.periodDays ?? form.periodDays,
                  }),
        };
    };

    const applyPreset = (days: number) => {
        form.periodDays = Math.max(
            minPeriodDays,
            Math.min(maxPeriodDays, days)
        );
        form.dateFrom = '';
        form.dateTo = '';
    };

    const setPriority = (priority: string) => {
        form.scorePriority = limits.scorePriorities.includes(priority)
            ? priority
            : limits.defaultScorePriority;
    };

    const loadAnalytics = async () => {
        if (!normalizedChatUsername()) {
            error.value = t('telegram.analytics.errors.channelRequired');

            return;
        }

        if (form.dateFrom && form.dateTo) {
            error.value = customRangeError(
                form.dateFrom,
                form.dateTo,
                customRangeMaxDays(),
                t
            );

            if (error.value !== null) {
                return;
            }
        }

        loading.value = true;
        error.value = null;
        previousPayload.value = null;

        try {
            const apiResult = await apiRequest<TelegramAnalyticsSummary>(
                summary.url({ query: buildQuery() }),
                {
                    method: 'GET',
                }
            );

            if (!apiResult.ok) {
                error.value =
                    apiResult.message ??
                    t('telegram.analytics.errors.loadFailed');
                payload.value = null;

                return;
            }

            payload.value = apiResult.data;

            previousPayload.value = apiResult.data.previousReport ?? null;
        } catch (exception) {
            error.value = resolveClientErrorMessage(
                exception,
                t('telegram.analytics.errors.loadFailed')
            );
            payload.value = null;
        } finally {
            loading.value = false;
        }
    };

    const showReport = (download: boolean) => {
        if (typeof window === 'undefined') {
            return;
        }

        const url = report.url({
            query: {
                ...buildQuery(payload.value),
                download: download ? 1 : undefined,
            },
        });
        window.open(url, '_blank', 'noopener,noreferrer');
    };

    const totalMessages = computed(
        () => payload.value?.summary.totals.messages ?? 0
    );
    const activePriority = computed<ScorePriority>(
        () => payload.value?.score.priority ?? form.scorePriority
    );

    return {
        periods,
        priorities: limits.scorePriorities,
        form,
        loading,
        error,
        payload,
        previousPayload,
        periodLabel,
        dateLimits,
        totalMessages,
        activePriority,
        applyPreset,
        setPriority,
        loadAnalytics,
        openReport: () => showReport(false),
        downloadReport: () => showReport(true),
    };
};
