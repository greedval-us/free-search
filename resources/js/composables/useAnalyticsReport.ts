import { computed, shallowRef } from 'vue';
import { apiRequest, resolveApiErrorMessage } from '@/lib/api';
import type { RouteQueryOptions } from '@/wayfinder';

type AnalyticsQuery = Record<string, string | number | undefined>;

export type AnalyticsReportOptions = {
    summaryUrl: string;
    reportUrl: (options: RouteQueryOptions) => string;
    locale: { value: string };
    failureMessage: () => string;
};

export const useAnalyticsReport = <T>(options: AnalyticsReportOptions) => {
    const loading = shallowRef(false);
    const error = shallowRef<string | null>(null);
    // The report endpoint looks up the snapshot using the submitted query.
    const snapshot = shallowRef<{ query: AnalyticsQuery; data: T } | null>(
        null
    );
    const result = computed(() => snapshot.value?.data ?? null);
    const canUseReportActions = computed(
        () => !loading.value && snapshot.value !== null
    );

    const load = async (query: AnalyticsQuery) => {
        if (loading.value) {
            return;
        }

        loading.value = true;
        error.value = null;

        try {
            const response = await apiRequest<T>(options.summaryUrl, { query });

            if (response.ok) {
                snapshot.value = { query, data: response.data };
            } else {
                error.value = resolveApiErrorMessage(
                    response.message,
                    options.failureMessage()
                );
            }
        } finally {
            loading.value = false;
        }
    };

    const showReport = (download: boolean) => {
        if (typeof window === 'undefined' || loading.value || !snapshot.value) {
            return;
        }

        const url = options.reportUrl({
            query: {
                ...snapshot.value.query,
                locale: options.locale.value,
                download: download ? 1 : undefined,
            },
        });
        window.open(url, '_blank', 'noopener,noreferrer');
    };

    return {
        load,
        loading,
        error,
        result,
        canUseReportActions,
        openReport: () => showReport(false),
        downloadReport: () => showReport(true),
    };
};
