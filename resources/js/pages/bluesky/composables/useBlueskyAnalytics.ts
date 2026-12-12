import { computed } from 'vue';
import { useSocialAnalytics } from '@/composables/useSocialAnalytics';
import { report, summary } from '@/routes/bluesky/analytics';
import type {
    BlueskyActor,
    BlueskyAnalyticsPayload,
    BlueskyHashtagProfile,
    BlueskyPageProps,
} from '../types';

type TranslateFn = (key: string) => string;

export const useBlueskyAnalytics = (
    t: TranslateFn,
    locale: { value: string },
    limits: BlueskyPageProps['searchLimits']
) => {
    const analytics = useSocialAnalytics<BlueskyAnalyticsPayload>(
        {
            summaryUrl: summary.url(),
            reportUrl: report.url,
            locale,
            failureMessage: () => t('bluesky.analytics.errors.requestFailed'),
        },
        limits
    );
    const { result } = analytics;
    const accountProfile = computed(() =>
        result.value?.meta.mode === 'account' && result.value.profile
            ? (result.value.profile as BlueskyActor)
            : null
    );
    const hashtagProfile = computed(() =>
        result.value?.meta.mode === 'hashtag' && result.value.profile
            ? (result.value.profile as BlueskyHashtagProfile)
            : null
    );

    return { ...analytics, accountProfile, hashtagProfile };
};
