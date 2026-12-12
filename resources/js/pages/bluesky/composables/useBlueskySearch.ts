import { computed, ref, shallowRef } from 'vue';
import { useLocaleFormatters } from '@/composables/useLocaleFormatters';
import { apiRequest, resolveApiErrorMessage } from '@/lib/api';
import { index as search } from '@/routes/bluesky/search';
import type {
    BlueskyPageProps,
    BlueskySearchForm,
    BlueskySearchPayload,
} from '../types';
import { BlueskySearchType as SearchType } from '../types';
import { createBlueskyCards } from './searchCards';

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
    const cards = shallowRef(createBlueskyCards(t, limits.default));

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

        cards.value = createBlueskyCards(t, response.data.meta.limit);
        submittedFilters = filters;
        result.value = response.data;
    };

    const { formatDate } = useLocaleFormatters(locale);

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
        cards,
    };
};
