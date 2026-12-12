import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from '@/composables/useI18n';
import type { TelegramPageProps } from '../types';
import {
    scorePriorityLabel,
    useTelegramAnalytics,
} from './useTelegramAnalytics';

export const useTelegramAnalyticsTab = () => {
    const { t } = useI18n();
    const page = usePage<TelegramPageProps>();

    const {
        periods,
        priorities,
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
        openReport,
        downloadReport,
    } = useTelegramAnalytics(
        t,
        page.props.analyticsLimits,
        () => page.props.customRangeMaxDays.analytics
    );

    const priorityLabel = (priority: string) => scorePriorityLabel(t, priority);
    const analyticsPanelCollapsed = ref(false);
    const canLoadAnalytics = computed(
        () => form.chatUsername.trim().length > 0
    );
    const canUseReportActions = computed(
        () => !loading.value && !!payload.value
    );
    const groupInfo = computed(() => payload.value?.groupInfo ?? null);
    const formatDelta = (
        current: number,
        previous: number | null
    ): string | null => {
        if (previous === null || previous === undefined) {
            return null;
        }

        if (previous === 0) {
            if (current === 0) {
                return '0%';
            }

            return 'n/a';
        }

        const delta = ((current - previous) / previous) * 100;
        const sign = delta > 0 ? '+' : '';

        return `${sign}${delta.toFixed(1)}%`;
    };

    const statCards = computed(() => {
        const summary = payload.value?.summary.totals;
        const previous = previousPayload.value?.summary.totals ?? null;

        if (!summary) {
            return [];
        }

        const metrics = [
            'messages',
            'views',
            'forwards',
            'replies',
            'reactions',
            'mediaPosts',
            'avgViewsPerPost',
            'avgInteractionsPerPost',
            'uniqueAuthors',
        ] as const;

        return metrics.map((key) => ({
            label: t(`telegram.analytics.stats.${key}`),
            value: summary[key],
            delta: formatDelta(summary[key], previous?.[key] ?? null),
        }));
    });
    const funnelStages = computed(
        () => payload.value?.summary.funnel?.stages ?? []
    );
    const audience = computed(() => payload.value?.summary.audience ?? null);
    const audienceCards = computed(() => {
        if (!audience.value) {
            return [];
        }

        return [
            {
                label: t('telegram.analytics.stats.activeAuthors'),
                value: audience.value.activeAuthors,
            },
            {
                label: t('telegram.analytics.stats.singleMessageAuthors'),
                value: audience.value.singleMessageAuthors,
            },
            {
                label: t('telegram.analytics.stats.returningAuthors'),
                value: audience.value.returningAuthors,
            },
            {
                label: t('telegram.analytics.stats.topAuthorShare'),
                value: `${audience.value.topAuthorShare}%`,
            },
            {
                label:
                    audience.value.topAuthorsLimit !== undefined
                        ? t('telegram.analytics.stats.topAuthorsShare', {
                              count: audience.value.topAuthorsLimit,
                          })
                        : t('telegram.analytics.stats.legacyTopAuthorsShare'),
                value: `${audience.value.topAuthorsShare ?? audience.value.top5AuthorsShare}%`,
            },
            {
                label: t('telegram.analytics.stats.concentrationIndex'),
                value: audience.value.concentrationIndex,
            },
        ];
    });

    const fraudSignals = computed(
        () => payload.value?.summary.fraudSignals ?? null
    );
    const opinionLeaders = computed(
        () => payload.value?.summary.opinionLeaders ?? []
    );

    return {
        t,
        periods,
        priorities,
        form,
        loading,
        error,
        payload,
        periodLabel,
        dateLimits,
        totalMessages,
        activePriority,
        applyPreset,
        setPriority,
        loadAnalytics,
        openReport,
        downloadReport,
        priorityLabel,
        analyticsPanelCollapsed,
        canLoadAnalytics,
        canUseReportActions,
        groupInfo,
        statCards,
        funnelStages,
        audience,
        audienceCards,
        fraudSignals,
        opinionLeaders,
    };
};
