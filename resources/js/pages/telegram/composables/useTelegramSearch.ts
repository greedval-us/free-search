import { nextTick, reactive, ref, shallowRef } from 'vue';
import TelegramSearchController from '@/actions/App/Http/Controllers/Telegram/TelegramSearchController';
import {
    isRepeatAutorunEnabled,
    readRepeatQueryInt,
    readRepeatQueryParam,
} from '@/composables/useRepeatQuery';
import { apiRequest, resolveClientErrorMessage } from '@/lib/api';
import type {
    CommentsResponse,
    CommentState,
    SearchItem,
    SearchResponse,
    TelegramPageProps,
} from '../types';

type TranslateFn = (key: string) => string;

export const useTelegramSearch = (
    t: TranslateFn,
    limits: TelegramPageProps['searchLimits']
) => {
    const form = reactive({
        chatUsername: '',
        q: '',
        fromUsername: '',
        dateFrom: '',
        dateTo: '',
        limit: limits.default,
    });

    const loading = ref(false);
    const loadingMore = ref(false);
    const error = ref<string | null>(null);
    const items = ref<SearchItem[]>([]);
    const total = ref<number | null>(0);
    const nextOffsetId = ref<number | null>(null);
    const hasMore = ref(false);
    const showAdvanced = ref(false);
    const searchPanelCollapsed = ref(false);
    const commentsByPost = ref<Record<number, CommentState>>({});
    const messagesContainerRef = ref<HTMLElement | null>(null);
    const replayedPost = shallowRef<{
        id: number;
        chatUsername: string;
        limit: number;
    } | null>(null);
    let submittedFilters: typeof form | null = null;

    const clampLimit = () => {
        const value = Number(form.limit);

        form.limit = Number.isFinite(value)
            ? Math.min(limits.max, Math.max(1, Math.trunc(value)))
            : limits.default;
    };

    const getMediaUrl = (postId: number) => {
        if (submittedFilters === null) {
            return;
        }

        const chatUsername = submittedFilters.chatUsername.replace(/^@+/, '');

        return TelegramSearchController.media([chatUsername, postId]).url;
    };

    const searchMessages = async (append = false) => {
        if (loading.value || loadingMore.value) {
            return;
        }

        if (append && (!hasMore.value || nextOffsetId.value === null)) {
            return;
        }

        if (!append) {
            clampLimit();
        }

        const filters = append
            ? submittedFilters
            : {
                  chatUsername: form.chatUsername.trim(),
                  q: form.q.trim(),
                  fromUsername: form.fromUsername.trim(),
                  dateFrom: form.dateFrom,
                  dateTo: form.dateTo,
                  limit: form.limit,
              };

        if (!filters?.chatUsername) {
            error.value = t('telegram.errors.channelRequired');

            return;
        }

        error.value = null;

        if (append) {
            loadingMore.value = true;
        } else {
            submittedFilters = filters;
            loading.value = true;
            items.value = [];
            commentsByPost.value = {};
            replayedPost.value = null;
            nextOffsetId.value = null;
            hasMore.value = false;
            total.value = 0;
        }

        try {
            const apiResult = await apiRequest<SearchResponse>(
                TelegramSearchController.messages({
                    query: {
                        ...filters,
                        offsetId: append ? (nextOffsetId.value ?? 0) : 0,
                    },
                }).url,
                { method: 'GET' }
            );

            if (!apiResult.ok) {
                error.value =
                    apiResult.errors?.fromUsername?.[0] ??
                    apiResult.message ??
                    t('telegram.errors.searchFailed');

                return;
            }

            const payload = apiResult.data;

            const incoming = payload.items ?? [];

            if (append) {
                const known = new Set(items.value.map((item) => item.id));

                for (const item of incoming) {
                    if (!known.has(item.id)) {
                        items.value.push(item);
                    }
                }
            } else {
                items.value = incoming;
            }

            total.value = payload.pagination.total ?? null;
            nextOffsetId.value = payload.pagination.nextOffsetId;
            hasMore.value = payload.pagination.hasMore;
        } catch (exception) {
            error.value = resolveClientErrorMessage(
                exception,
                t('telegram.errors.unknownSearchError')
            );
        } finally {
            loading.value = false;
            loadingMore.value = false;
        }
    };

    const getCommentState = (postId: number): CommentState => {
        if (!commentsByPost.value[postId]) {
            commentsByPost.value[postId] = {
                open: false,
                loading: false,
                loaded: false,
                error: null,
                items: [],
                total: 0,
                hasMore: false,
                nextOffsetId: null,
            };
        }

        return commentsByPost.value[postId];
    };

    const preservePostPosition = async (
        postId: number,
        action: () => Promise<void> | void
    ) => {
        const container = messagesContainerRef.value;
        const selector = `[data-post-id="${postId}"]`;
        const postElement =
            container?.querySelector<HTMLElement>(selector) ?? null;
        const beforeTop = postElement?.getBoundingClientRect().top ?? null;

        await action();
        await nextTick();

        if (!container || !postElement || beforeTop === null) {
            return;
        }

        const afterTop = postElement.getBoundingClientRect().top;
        container.scrollTop += afterTop - beforeTop;
    };

    const loadComments = async (postId: number, append = false) => {
        const replay = replayedPost.value;
        const chatUsername =
            replay?.chatUsername ?? submittedFilters?.chatUsername;

        if (!chatUsername) {
            return;
        }

        const state = getCommentState(postId);

        if (state.loading || (append && !state.hasMore)) {
            return;
        }

        await preservePostPosition(postId, async () => {
            state.loading = true;
            state.error = null;

            try {
                const apiResult = await apiRequest<CommentsResponse>(
                    TelegramSearchController.comments({
                        query: {
                            chatUsername,
                            postId,
                            offsetId: append ? (state.nextOffsetId ?? 0) : 0,
                            limit: replay?.limit ?? limits.commentsDefault,
                        },
                    }).url,
                    { method: 'GET' }
                );

                if (!apiResult.ok) {
                    state.error =
                        apiResult.message ??
                        t('telegram.errors.commentsFailed');

                    if (!append) {
                        state.items = [];
                        state.total = 0;
                        state.hasMore = false;
                        state.nextOffsetId = null;
                        state.loaded = false;
                    }

                    return;
                }

                const payload = apiResult.data;

                const incoming = payload.items ?? [];

                if (append) {
                    const known = new Set(state.items.map((item) => item.id));

                    for (const comment of incoming) {
                        if (!known.has(comment.id)) {
                            state.items.push(comment);
                        }
                    }
                } else {
                    state.items = incoming;
                }

                state.total = Number(
                    payload?.pagination?.total ?? state.items.length
                );
                state.hasMore = Boolean(payload?.pagination?.hasMore);
                state.nextOffsetId = payload?.pagination?.nextOffsetId ?? null;
                state.loaded = true;
            } catch (exception) {
                state.error = resolveClientErrorMessage(
                    exception,
                    t('telegram.errors.commentsFailed')
                );

                if (!append) {
                    state.items = [];
                    state.total = 0;
                    state.hasMore = false;
                    state.nextOffsetId = null;
                    state.loaded = false;
                }
            } finally {
                state.loading = false;
            }
        });
    };

    const toggleComments = async (postId: number) => {
        const state = getCommentState(postId);

        await preservePostPosition(postId, async () => {
            state.open = !state.open;
        });

        if (state.open && !state.loaded && !state.loading) {
            await loadComments(postId, false);
        }
    };

    const restoreSearch = async (params: URLSearchParams) => {
        const tab = readRepeatQueryParam(params, ['tab']);

        if (tab && tab !== 'search') {
            return;
        }

        const chatUsername = readRepeatQueryParam(params, ['chatUsername']);
        form.chatUsername = chatUsername;
        const autorun = isRepeatAutorunEnabled(params) && chatUsername !== '';
        const limit = readRepeatQueryInt(params, 'limit');

        if (params.has('postId')) {
            const id = readRepeatQueryInt(params, 'postId');

            if (!autorun || !id || !Number.isSafeInteger(id)) {
                return;
            }

            // A saved thread may be many pages back in the channel history.
            // The comments endpoint accepts the post ID directly.
            replayedPost.value = {
                id,
                chatUsername,
                limit: Math.min(
                    limits.commentsMax,
                    Math.max(1, limit ?? limits.commentsDefault)
                ),
            };
            getCommentState(id).open = true;
            await loadComments(id);

            return;
        }

        form.q = readRepeatQueryParam(params, ['q']);
        form.fromUsername = readRepeatQueryParam(params, ['fromUsername']);
        form.dateFrom = readRepeatQueryParam(params, ['dateFrom']);
        form.dateTo = readRepeatQueryParam(params, ['dateTo']);
        form.limit = limit ?? limits.default;
        clampLimit();

        if (autorun) {
            await searchMessages();
        }
    };

    return {
        form,
        loading,
        loadingMore,
        error,
        items,
        total,
        nextOffsetId,
        hasMore,
        showAdvanced,
        searchPanelCollapsed,
        commentsByPost,
        messagesContainerRef,
        clampLimit,
        getMediaUrl,
        replayedPost,
        restoreSearch,
        searchMessages,
        getCommentState,
        loadComments,
        toggleComments,
    };
};
