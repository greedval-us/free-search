import type { Ref } from 'vue';
import { computed, ref } from 'vue';
import { useLocaleFormatters } from '@/composables/useLocaleFormatters';
import { apiRequest, resolveApiErrorMessage } from '@/lib/api';
import { feed, followers, follows } from '@/routes/bluesky/actors';
import { likes, reposts, thread } from '@/routes/bluesky/posts';
import { index as search } from '@/routes/bluesky/search';
import type {
    BlueskyActor,
    BlueskyActorDetailsState,
    BlueskyActorListPayload,
    BlueskyInteractionPayload,
    BlueskyInteractionState,
    BlueskyPageProps,
    BlueskyPostListPayload,
    BlueskySearchForm,
    BlueskySearchPayload,
    BlueskyPost,
    BlueskyThreadPayload,
    BlueskyThreadState,
} from '../types';
import {
    BlueskyPostEngagementKind as PostEngagementKind,
    BlueskySearchType as SearchType,
} from '../types';

type TranslateFn = (key: string) => string;

const createSearchForm = ({
    searchLimits,
    searchDefaults,
}: BlueskyPageProps): BlueskySearchForm => ({
    q: '',
    type: searchDefaults.type,
    limit: searchLimits.default,
    sort: searchDefaults.sort,
    language: '',
    author: '',
    mentions: '',
    domain: '',
    url: '',
    tag: '',
    since: '',
    until: '',
});

const createInteractionState = (): BlueskyInteractionState => ({
    open: false,
    loading: false,
    loadingMore: false,
    error: null,
    items: [],
    hasMore: false,
    nextCursor: null,
});

const createThreadState = (): BlueskyThreadState => ({
    open: false,
    loading: false,
    error: null,
    root: null,
    ancestors: [],
    replies: [],
});

const createActorDetailsState = (): BlueskyActorDetailsState => ({
    postsOpen: false,
    followersOpen: false,
    followsOpen: false,
    postsLoading: false,
    followersLoading: false,
    followsLoading: false,
    postsLoadingMore: false,
    followersLoadingMore: false,
    followsLoadingMore: false,
    postsError: null,
    followersError: null,
    followsError: null,
    posts: [],
    followers: [],
    follows: [],
    postsHasMore: false,
    followersHasMore: false,
    followsHasMore: false,
    postsNextCursor: null,
    followersNextCursor: null,
    followsNextCursor: null,
});

type PagedPayload<TItem> = {
    items: TItem[];
    pagination: {
        hasMore: boolean;
        nextCursor: string | null;
    };
};

type ActorDetailHandler = {
    load: (actor: BlueskyActor, append?: boolean) => Promise<void>;
    toggle: (actor: BlueskyActor) => Promise<void>;
};

const ensureStateInMap = <TState>(
    store: Ref<Record<string, TState>>,
    key: string,
    createState: () => TState
): TState => {
    if (!store.value[key]) {
        store.value[key] = createState();
    }

    return store.value[key];
};

export const useBlueskySearch = (
    t: TranslateFn,
    locale: { value: string },
    props: BlueskyPageProps
) => {
    const { searchLimits: limits } = props;
    const form = ref(createSearchForm(props));
    let submittedFilters: BlueskySearchForm | null = null;
    let searchVersion = 0;
    const loading = ref(false);
    const loadingMore = ref(false);
    const error = ref<string | null>(null);
    const result = ref<BlueskySearchPayload | null>(null);
    const showAdvanced = ref(false);
    const searchPanelCollapsed = ref(false);
    const likesByPostId = ref<Record<string, BlueskyInteractionState>>({});
    const repostsByPostId = ref<Record<string, BlueskyInteractionState>>({});
    const threadByPostId = ref<Record<string, BlueskyThreadState>>({});
    const actorDetailsByDid = ref<Record<string, BlueskyActorDetailsState>>({});

    const canSearch = computed(() => form.value.q.trim().length > 0);
    const totalShown = computed(
        () =>
            (result.value?.posts.length ?? 0) +
            (result.value?.actors.length ?? 0)
    );
    const nextPage = computed(() => {
        if (!result.value) {
            return null;
        }

        const { meta, pagination } = result.value;
        const { posts, actors } = pagination;
        const postsCursor = posts.hasMore ? posts.nextCursor : null;
        const actorsCursor = actors.hasMore ? actors.nextCursor : null;

        if (meta.type === SearchType.All) {
            return postsCursor || actorsCursor
                ? { postsCursor, actorsCursor }
                : null;
        }

        const cursor =
            meta.type === SearchType.Posts ? postsCursor : actorsCursor;

        return cursor ? { cursor } : null;
    });
    const hasMore = computed(() => nextPage.value !== null);

    const clampLimit = () => {
        const value = Number(form.value.limit);
        form.value.limit = Number.isFinite(value)
            ? Math.min(limits.max, Math.max(1, Math.trunc(value)))
            : limits.default;
    };

    const runSearch = async (append = false) => {
        if (append && (loading.value || loadingMore.value || !hasMore.value)) {
            return;
        }

        if (!append) {
            clampLimit();
        }

        const filters = append ? submittedFilters : { ...form.value };

        if (!filters) {
            return;
        }

        const version = ++searchVersion;
        loadingMore.value = append;
        loading.value = !append;
        error.value = null;

        const response = await apiRequest<BlueskySearchPayload>(search.url(), {
            query: {
                ...Object.fromEntries(
                    Object.entries(filters).filter(([, value]) => value !== '')
                ),
                ...(append ? nextPage.value : {}),
            },
        });

        if (version !== searchVersion) {
            return;
        }

        loading.value = false;
        loadingMore.value = false;

        if (!response.ok) {
            error.value = resolveApiErrorMessage(
                response.message,
                t('bluesky.errors.requestFailed')
            );

            return;
        }

        if (append && result.value) {
            result.value = {
                ...response.data,
                posts: [...result.value.posts, ...response.data.posts],
                actors: [...result.value.actors, ...response.data.actors],
            };

            return;
        }

        submittedFilters = filters;
        result.value = response.data;
    };

    const { formatDate } = useLocaleFormatters(locale);

    const ensureInteractionState = (kind: PostEngagementKind, postId: string) =>
        ensureStateInMap(
            kind === PostEngagementKind.Likes ? likesByPostId : repostsByPostId,
            postId,
            createInteractionState
        );

    const ensureLikesState = (postId: string) =>
        ensureInteractionState(PostEngagementKind.Likes, postId);

    const ensureRepostsState = (postId: string) =>
        ensureInteractionState(PostEngagementKind.Reposts, postId);

    const ensureThreadState = (postId: string) => {
        if (!threadByPostId.value[postId]) {
            threadByPostId.value[postId] = createThreadState();
        }

        return threadByPostId.value[postId];
    };

    const ensureActorDetailsState = (actorDid: string) =>
        ensureStateInMap(actorDetailsByDid, actorDid, createActorDetailsState);

    const loadInteraction = async (
        kind: PostEngagementKind,
        post: BlueskyPost,
        append = false
    ) => {
        const state = ensureInteractionState(kind, post.id);

        if ((append && state.loadingMore) || (!append && state.loading)) {
            return;
        }

        if (append) {
            state.loadingMore = true;
        } else {
            state.loading = true;
            state.error = null;
        }

        const response = await apiRequest<BlueskyInteractionPayload>(
            kind === PostEngagementKind.Likes ? likes.url() : reposts.url(),
            {
                query: {
                    uri: post.uri,
                    limit: result.value?.meta.limit ?? limits.default,
                    cursor: append
                        ? (state.nextCursor ?? undefined)
                        : undefined,
                    ...(kind === PostEngagementKind.Likes
                        ? { cid: post.cid }
                        : {}),
                },
            }
        );

        state.loading = false;
        state.loadingMore = false;

        if (!response.ok) {
            state.error = resolveApiErrorMessage(
                response.message,
                t('bluesky.errors.requestFailed')
            );

            return;
        }

        state.items = append
            ? [...state.items, ...response.data.items]
            : response.data.items;
        state.hasMore = response.data.pagination.hasMore;
        state.nextCursor = response.data.pagination.nextCursor;
    };

    const loadLikes = async (post: BlueskyPost, append = false) =>
        loadInteraction(PostEngagementKind.Likes, post, append);

    const loadReposts = async (post: BlueskyPost, append = false) =>
        loadInteraction(PostEngagementKind.Reposts, post, append);

    const loadThread = async (post: BlueskyPost) => {
        const state = ensureThreadState(post.id);

        if (state.loading) {
            return;
        }

        state.loading = true;
        state.error = null;

        const response = await apiRequest<BlueskyThreadPayload>(thread.url(), {
            query: {
                uri: post.uri,
                depth: 6,
                parentHeight: 6,
            },
        });

        state.loading = false;

        if (!response.ok) {
            state.error = resolveApiErrorMessage(
                response.message,
                t('bluesky.errors.requestFailed')
            );

            return;
        }

        state.root = response.data.root;
        state.ancestors = response.data.ancestors;
        state.replies = response.data.replies;
    };

    const toggleInteraction = async (
        kind: PostEngagementKind,
        post: BlueskyPost
    ) => {
        const state = ensureInteractionState(kind, post.id);
        state.open = !state.open;

        if (!state.open || state.loading || state.items.length > 0) {
            return;
        }

        await loadInteraction(kind, post);
    };

    const toggleLikes = async (post: BlueskyPost) =>
        toggleInteraction(PostEngagementKind.Likes, post);

    const toggleReposts = async (post: BlueskyPost) =>
        toggleInteraction(PostEngagementKind.Reposts, post);

    const toggleThread = async (post: BlueskyPost) => {
        const state = ensureThreadState(post.id);
        state.open = !state.open;

        if (!state.open || state.loading || state.root !== null) {
            return;
        }

        await loadThread(post);
    };

    const createActorDetailHandler = <
        TItem,
        TPayload extends PagedPayload<TItem>,
    >(options: {
        endpoint: () => string;
        isOpen: (state: BlueskyActorDetailsState) => boolean;
        setOpen: (state: BlueskyActorDetailsState, value: boolean) => void;
        isLoading: (state: BlueskyActorDetailsState) => boolean;
        setLoading: (state: BlueskyActorDetailsState, value: boolean) => void;
        isLoadingMore: (state: BlueskyActorDetailsState) => boolean;
        setLoadingMore: (
            state: BlueskyActorDetailsState,
            value: boolean
        ) => void;
        setError: (
            state: BlueskyActorDetailsState,
            value: string | null
        ) => void;
        getItems: (state: BlueskyActorDetailsState) => TItem[];
        setItems: (state: BlueskyActorDetailsState, items: TItem[]) => void;
        setHasMore: (state: BlueskyActorDetailsState, value: boolean) => void;
        getNextCursor: (state: BlueskyActorDetailsState) => string | null;
        setNextCursor: (
            state: BlueskyActorDetailsState,
            value: string | null
        ) => void;
    }): ActorDetailHandler => {
        const load = async (actor: BlueskyActor, append = false) => {
            const state = ensureActorDetailsState(actor.did);

            if (
                (append && options.isLoadingMore(state)) ||
                (!append && options.isLoading(state))
            ) {
                return;
            }

            if (append) {
                options.setLoadingMore(state, true);
            } else {
                options.setLoading(state, true);
                options.setError(state, null);
            }

            const response = await apiRequest<TPayload>(options.endpoint(), {
                query: {
                    actor: actor.did || actor.handle,
                    limit: result.value?.meta.limit ?? limits.default,
                    cursor: append
                        ? (options.getNextCursor(state) ?? undefined)
                        : undefined,
                },
            });

            options.setLoading(state, false);
            options.setLoadingMore(state, false);

            if (!response.ok) {
                options.setError(
                    state,
                    resolveApiErrorMessage(
                        response.message,
                        t('bluesky.errors.requestFailed')
                    )
                );

                return;
            }

            const items = append
                ? [...options.getItems(state), ...response.data.items]
                : response.data.items;

            options.setItems(state, items);
            options.setHasMore(state, response.data.pagination.hasMore);
            options.setNextCursor(state, response.data.pagination.nextCursor);
        };

        const toggle = async (actor: BlueskyActor) => {
            const state = ensureActorDetailsState(actor.did);
            const nextOpenState = !options.isOpen(state);
            options.setOpen(state, nextOpenState);

            if (
                !nextOpenState ||
                options.isLoading(state) ||
                options.getItems(state).length > 0
            ) {
                return;
            }

            await load(actor);
        };

        return { load, toggle };
    };

    const actorPostsHandler = createActorDetailHandler<
        BlueskyPost,
        BlueskyPostListPayload
    >({
        endpoint: feed.url,
        isOpen: (state) => state.postsOpen,
        setOpen: (state, value) => {
            state.postsOpen = value;
        },
        isLoading: (state) => state.postsLoading,
        setLoading: (state, value) => {
            state.postsLoading = value;
        },
        isLoadingMore: (state) => state.postsLoadingMore,
        setLoadingMore: (state, value) => {
            state.postsLoadingMore = value;
        },
        setError: (state, value) => {
            state.postsError = value;
        },
        getItems: (state) => state.posts,
        setItems: (state, items) => {
            state.posts = items;
        },
        setHasMore: (state, value) => {
            state.postsHasMore = value;
        },
        getNextCursor: (state) => state.postsNextCursor,
        setNextCursor: (state, value) => {
            state.postsNextCursor = value;
        },
    });

    const actorFollowersHandler = createActorDetailHandler<
        BlueskyActor,
        BlueskyActorListPayload
    >({
        endpoint: followers.url,
        isOpen: (state) => state.followersOpen,
        setOpen: (state, value) => {
            state.followersOpen = value;
        },
        isLoading: (state) => state.followersLoading,
        setLoading: (state, value) => {
            state.followersLoading = value;
        },
        isLoadingMore: (state) => state.followersLoadingMore,
        setLoadingMore: (state, value) => {
            state.followersLoadingMore = value;
        },
        setError: (state, value) => {
            state.followersError = value;
        },
        getItems: (state) => state.followers,
        setItems: (state, items) => {
            state.followers = items;
        },
        setHasMore: (state, value) => {
            state.followersHasMore = value;
        },
        getNextCursor: (state) => state.followersNextCursor,
        setNextCursor: (state, value) => {
            state.followersNextCursor = value;
        },
    });

    const actorFollowsHandler = createActorDetailHandler<
        BlueskyActor,
        BlueskyActorListPayload
    >({
        endpoint: follows.url,
        isOpen: (state) => state.followsOpen,
        setOpen: (state, value) => {
            state.followsOpen = value;
        },
        isLoading: (state) => state.followsLoading,
        setLoading: (state, value) => {
            state.followsLoading = value;
        },
        isLoadingMore: (state) => state.followsLoadingMore,
        setLoadingMore: (state, value) => {
            state.followsLoadingMore = value;
        },
        setError: (state, value) => {
            state.followsError = value;
        },
        getItems: (state) => state.follows,
        setItems: (state, items) => {
            state.follows = items;
        },
        setHasMore: (state, value) => {
            state.followsHasMore = value;
        },
        getNextCursor: (state) => state.followsNextCursor,
        setNextCursor: (state, value) => {
            state.followsNextCursor = value;
        },
    });

    const loadActorPosts = actorPostsHandler.load;
    const loadActorFollowers = actorFollowersHandler.load;
    const loadActorFollows = actorFollowsHandler.load;

    const toggleActorPosts = actorPostsHandler.toggle;
    const toggleActorFollowers = actorFollowersHandler.toggle;
    const toggleActorFollows = actorFollowsHandler.toggle;

    return {
        limitMax: limits.max,
        form,
        loading,
        loadingMore,
        error,
        result,
        showAdvanced,
        searchPanelCollapsed,
        canSearch,
        totalShown,
        hasMore,
        clampLimit,
        runSearch,
        formatDate,
        ensureLikesState,
        ensureRepostsState,
        ensureThreadState,
        ensureActorDetailsState,
        toggleLikes,
        toggleReposts,
        toggleThread,
        loadLikes,
        loadReposts,
        toggleActorPosts,
        toggleActorFollowers,
        toggleActorFollows,
        loadActorPosts,
        loadActorFollowers,
        loadActorFollows,
    };
};
