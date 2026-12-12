<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import AnalyticsActionEmptyState from '@/components/ui/analytics/AnalyticsActionEmptyState.vue';
import AnalyticsChipSection from '@/components/ui/analytics/AnalyticsChipSection.vue';
import AnalyticsListSection from '@/components/ui/analytics/AnalyticsListSection.vue';
import AnalyticsMetricGrid from '@/components/ui/analytics/AnalyticsMetricGrid.vue';
import AnalyticsRankSection from '@/components/ui/analytics/AnalyticsRankSection.vue';
import AnalyticsSampleGrid from '@/components/ui/analytics/AnalyticsSampleGrid.vue';
import AnalyticsTimelineSection from '@/components/ui/analytics/AnalyticsTimelineSection.vue';
import HashtagProfileCard from '@/components/ui/HashtagProfileCard.vue';
import IntelResultPanel from '@/components/ui/IntelResultPanel.vue';
import SectionCard from '@/components/ui/SectionCard.vue';
import { useI18n } from '@/composables/useI18n';
import { useLocaleFormatters } from '@/composables/useLocaleFormatters';
import SocialAnalyticsControls from '@/features/social-analytics/SocialAnalyticsControls.vue';
import { useSocialBreakdown } from '@/features/social-analytics/useSocialBreakdown';
import BlueskyActorProfileCard from '../components/BlueskyActorProfileCard.vue';
import BlueskyCompactPostCard from '../components/BlueskyCompactPostCard.vue';
import { useBlueskyAnalytics } from '../composables/useBlueskyAnalytics';
import type { BlueskyPageProps } from '../types';

const { t, locale } = useI18n();
const page = usePage<BlueskyPageProps>();

const {
    limitMax,
    pagesMax,
    form,
    loading,
    error,
    result,
    panelCollapsed,
    canRun,
    canUseReportActions,
    accountProfile,
    hashtagProfile,
    clampLimit,
    clampPages,
    runAnalytics,
    openReport,
    downloadReport,
    initializeFromRepeatQuery,
} = useBlueskyAnalytics(t, locale, page.props.searchLimits);

onMounted(() => {
    initializeFromRepeatQuery();
});

const { formatNumber: fmt, formatDate } = useLocaleFormatters(locale);

const primaryMetrics = computed(() =>
    result.value
        ? [
              {
                  title: t('bluesky.analytics.metrics.posts'),
                  value: fmt(result.value.summary.postsCount),
              },
              {
                  title: t('bluesky.analytics.metrics.authors'),
                  value: fmt(result.value.summary.uniqueAuthorsCount),
              },
              {
                  title: t('bluesky.analytics.metrics.languages'),
                  value: fmt(result.value.summary.uniqueLanguagesCount),
              },
              {
                  title: t('bluesky.analytics.metrics.mediaPosts'),
                  value: fmt(result.value.summary.postsWithMediaCount),
              },
              {
                  title: t('bluesky.analytics.metrics.linkPosts'),
                  value: fmt(result.value.summary.postsWithLinksCount),
              },
          ]
        : []
);

const engagementMetrics = computed(() =>
    result.value
        ? [
              {
                  title: t('bluesky.analytics.metrics.replyPosts'),
                  value: fmt(result.value.summary.replyPostsCount),
              },
              {
                  title: t('bluesky.analytics.metrics.repliesTotal'),
                  value: fmt(result.value.summary.totalReplies),
              },
              {
                  title: t('bluesky.analytics.metrics.repostsTotal'),
                  value: fmt(result.value.summary.totalReposts),
              },
              {
                  title: t('bluesky.analytics.metrics.likesTotal'),
                  value: fmt(result.value.summary.totalLikes),
              },
              {
                  title: t('bluesky.analytics.metrics.quotesTotal'),
                  value: fmt(result.value.summary.totalQuotes),
              },
          ]
        : []
);

const { sampleItems, topDomains, topTags, topLanguages } = useSocialBreakdown(
    'bluesky',
    result
);

const timelineItems = computed(() => [
    {
        key: 'posts',
        label: t('bluesky.analytics.metrics.posts'),
        value: '',
    },
    {
        key: 'postsWithMedia',
        label: t('bluesky.analytics.metrics.mediaPosts'),
        value: '',
    },
    {
        key: 'postsWithLinks',
        label: t('bluesky.analytics.metrics.linkPosts'),
        value: '',
    },
    { key: 'replies', label: t('bluesky.metrics.replies'), value: '' },
    { key: 'reposts', label: t('bluesky.metrics.reposts'), value: '' },
    { key: 'likes', label: t('bluesky.metrics.likes'), value: '' },
    { key: 'quotes', label: t('bluesky.metrics.quotes'), value: '' },
]);

const timelinePoints = computed(
    () =>
        result.value?.timeline.map((point) => ({
            day: point.day,
            values: [
                { key: 'posts', value: point.posts },
                { key: 'postsWithMedia', value: point.postsWithMedia },
                { key: 'postsWithLinks', value: point.postsWithLinks },
                { key: 'replies', value: point.replies },
                { key: 'reposts', value: point.reposts },
                { key: 'likes', value: point.likes },
                { key: 'quotes', value: point.quotes },
            ],
        })) ?? []
);

const topAuthors = computed(
    () =>
        result.value?.topAuthors.map((author) => ({
            key: author.did,
            title: author.displayName || author.handle,
            subtitle: `@${author.handle}`,
            caption: t('bluesky.analytics.usesInSample'),
            value: author.count,
        })) ?? []
);

const topMentions = computed(
    () =>
        result.value?.topMentions.map((mention) => ({
            key: mention.did,
            title: mention.displayName || mention.handle || mention.did,
            subtitle: mention.handle ? `@${mention.handle}` : mention.did,
            caption: t('bluesky.analytics.mentionsInSample'),
            value: mention.count,
            link: mention.url,
            linkLabel: t('bluesky.common.openProfile'),
        })) ?? []
);

const hashtagProfileStats = computed(() =>
    hashtagProfile.value
        ? [
              {
                  label: t('bluesky.metrics.uses'),
                  value: hashtagProfile.value.history[0]?.uses ?? 0,
              },
              {
                  label: t('bluesky.metrics.accounts'),
                  value: hashtagProfile.value.history[0]?.accounts ?? 0,
              },
          ]
        : []
);
</script>

<template>
    <SocialAnalyticsControls
        v-model="form"
        v-model:collapsed="panelCollapsed"
        source="bluesky"
        :limit-max="limitMax"
        :pages-max="pagesMax"
        :error="error"
        :loading="loading"
        :can-run="canRun"
        :can-use-report-actions="canUseReportActions"
        @run="runAnalytics"
        @open-report="openReport"
        @download-report="downloadReport"
        @clamp-limit="clampLimit"
        @clamp-pages="clampPages"
    />

    <IntelResultPanel>
        <div class="intel-scroll min-h-0 flex-1 space-y-4 overflow-y-auto pr-1">
            <AnalyticsActionEmptyState
                v-if="!result"
                :title="t('bluesky.analytics.empty.title')"
                :description="t('bluesky.analytics.empty.description')"
                :action-label="t('bluesky.analytics.refresh')"
                :loading-label="t('bluesky.analytics.loading')"
                :loading="loading"
                :disabled="!canRun"
                @action="runAnalytics"
            />

            <template v-else>
                <SectionCard
                    v-if="accountProfile"
                    :title="t('bluesky.analytics.accountProfile')"
                >
                    <BlueskyActorProfileCard :actor="accountProfile" />
                </SectionCard>

                <SectionCard
                    v-if="hashtagProfile"
                    :title="t('bluesky.analytics.hashtagProfile')"
                >
                    <HashtagProfileCard
                        :name="hashtagProfile.name"
                        :url="hashtagProfile.url"
                        :open-label="t('bluesky.common.openSearch')"
                        :stats="hashtagProfileStats"
                        :history="hashtagProfile.history"
                        :uses-label="t('bluesky.metrics.uses')"
                        :accounts-label="t('bluesky.metrics.accounts')"
                    />
                </SectionCard>

                <AnalyticsMetricGrid
                    :items="primaryMetrics"
                    grid-class="sm:grid-cols-2 xl:grid-cols-5"
                />

                <AnalyticsMetricGrid
                    :items="engagementMetrics"
                    grid-class="sm:grid-cols-2 xl:grid-cols-5"
                />

                <AnalyticsSampleGrid
                    :title="t('bluesky.analytics.sample')"
                    :items="sampleItems"
                />

                <section class="grid gap-4 xl:grid-cols-2">
                    <AnalyticsTimelineSection
                        :title="t('bluesky.analytics.timeline')"
                        :items="timelineItems"
                        :points="timelinePoints"
                        :empty-text="t('bluesky.analytics.noTimeline')"
                    />

                    <AnalyticsListSection
                        :title="t('bluesky.analytics.topPosts')"
                        :has-items="result.topPosts.length > 0"
                        :empty-text="t('bluesky.analytics.noTopPosts')"
                    >
                        <BlueskyCompactPostCard
                            v-for="post in result.topPosts"
                            :key="post.id"
                            :post="post"
                            :format-date="formatDate"
                        />
                    </AnalyticsListSection>
                </section>

                <section class="grid gap-4 xl:grid-cols-2">
                    <AnalyticsChipSection
                        :title="t('bluesky.analytics.topDomains')"
                        :items="topDomains"
                        :empty-text="t('bluesky.analytics.noDomains')"
                    />

                    <AnalyticsChipSection
                        :title="t('bluesky.analytics.topTags')"
                        :items="topTags"
                        :empty-text="t('bluesky.analytics.noTags')"
                    />
                </section>

                <section class="grid gap-4 xl:grid-cols-3">
                    <AnalyticsRankSection
                        :title="t('bluesky.analytics.topAuthors')"
                        :items="topAuthors"
                        :empty-text="t('bluesky.analytics.noAuthors')"
                    />

                    <AnalyticsRankSection
                        :title="t('bluesky.analytics.topMentions')"
                        :items="topMentions"
                        :empty-text="t('bluesky.analytics.noMentions')"
                    />

                    <AnalyticsRankSection
                        :title="t('bluesky.analytics.topLanguages')"
                        :items="topLanguages"
                        :empty-text="t('bluesky.analytics.noLanguages')"
                    />
                </section>
            </template>
        </div>
    </IntelResultPanel>
</template>
