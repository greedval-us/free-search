import { computed, ref, shallowRef } from 'vue';
import { useLocaleFormatters } from '@/composables/useLocaleFormatters';
import { apiRequest, resolveApiErrorMessage } from '@/lib/api';
import { index as search } from '@/routes/mastodon/search';
import type {
    MastodonPageProps,
    MastodonSearchForm,
    MastodonSearchPayload,
} from '../types';
import { createMastodonCards } from './searchCards';

type TranslateFn = (key: string) => string;

const createSearchForm = ({
    searchLimits,
    searchDefaults,
}: MastodonPageProps): MastodonSearchForm => ({
    q: '',
    type: searchDefaults.type,
    limit: searchLimits.default,
    resolve: false,
    author: '',
    dateFrom: '',
    dateTo: '',
    language: '',
    hasMedia: '',
    hasLinks: '',
    hasReplies: '',
    instanceDomain: '',
});

const normalizeBooleanFilter = (value: string): string | undefined => {
    if (value === 'true' || value === 'false') {
        return value;
    }

    return undefined;
};

export const useMastodonSearch = (
    t: TranslateFn,
    locale: { value: string },
    props: MastodonPageProps
) => {
    const { searchLimits } = props;
    const form = ref(createSearchForm(props));
    const loading = ref(false);
    const loadingMore = ref(false);
    const error = ref<string | null>(null);
    const result = ref<MastodonSearchPayload | null>(null);
    const showAdvanced = ref(false);
    const searchPanelCollapsed = ref(false);
    const cards = shallowRef(createMastodonCards(t, searchLimits.default));
    let submittedFilters: MastodonSearchForm | null = null;
    let searchVersion = 0;

    const canSearch = computed(() => form.value.q.trim().length > 0);
    const showsRepliesFilter = computed(() => form.value.type === 'statuses');
    const showsStatusFilters = computed(() => form.value.type === 'statuses');
    const totalShown = computed(
        () =>
            (result.value?.statuses.length ?? 0) +
            (result.value?.accounts.length ?? 0) +
            (result.value?.hashtags.length ?? 0)
    );

    const clampLimit = () => {
        const value = Number(form.value.limit);
        form.value.limit = Number.isFinite(value)
            ? Math.min(searchLimits.max, Math.max(1, Math.trunc(value)))
            : searchLimits.default;
    };

    const { formatDate } = useLocaleFormatters(locale);

    const runSearch = async (append = false) => {
        if (
            append &&
            (loading.value ||
                loadingMore.value ||
                !result.value?.pagination.hasMore ||
                result.value.pagination.nextOffset === null)
        ) {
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
        const includeStatus = filters.type === 'statuses';
        loadingMore.value = append;
        loading.value = !append;
        error.value = null;

        const response = await apiRequest<MastodonSearchPayload>(search.url(), {
            query: {
                q: filters.q,
                type: filters.type,
                limit: filters.limit,
                resolve: filters.resolve ? 'true' : undefined,
                language: filters.language || undefined,
                author: includeStatus ? filters.author || undefined : undefined,
                dateFrom: includeStatus
                    ? filters.dateFrom || undefined
                    : undefined,
                dateTo: includeStatus ? filters.dateTo || undefined : undefined,
                hasMedia: normalizeBooleanFilter(filters.hasMedia),
                hasLinks: normalizeBooleanFilter(filters.hasLinks),
                hasReplies: includeStatus
                    ? normalizeBooleanFilter(filters.hasReplies)
                    : undefined,
                instanceDomain: filters.instanceDomain || undefined,
                offset: append ? (result.value?.pagination.nextOffset ?? 0) : 0,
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
                t('mastodon.errors.requestFailed')
            );

            return;
        }

        if (append && result.value) {
            result.value = {
                ...response.data,
                statuses: [...result.value.statuses, ...response.data.statuses],
                accounts: [...result.value.accounts, ...response.data.accounts],
                hashtags: [...result.value.hashtags, ...response.data.hashtags],
            };

            return;
        }

        cards.value = createMastodonCards(t, filters.limit);
        submittedFilters = filters;
        result.value = response.data;
    };

    return {
        limitMax: searchLimits.max,
        form,
        loading,
        loadingMore,
        error,
        result,
        showAdvanced,
        searchPanelCollapsed,
        canSearch,
        showsRepliesFilter,
        showsStatusFilters,
        totalShown,
        clampLimit,
        formatDate,
        cards,
        runSearch,
    };
};
