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
import { useSocialAnalytics } from '@/composables/useSocialAnalytics';
import SocialAnalyticsControls from '@/features/social-analytics/SocialAnalyticsControls.vue';
import { useSocialBreakdown } from '@/features/social-analytics/useSocialBreakdown';
import { report, summary } from '@/routes/mastodon/analytics';
import MastodonAccountCard from '../components/MastodonAccountCard.vue';
import MastodonStatusCard from '../components/MastodonStatusCard.vue';
import type {
    MastodonAccount,
    MastodonAnalyticsPayload,
    MastodonHashtag,
    MastodonPageProps,
} from '../types';

const { t, locale } = useI18n();
const { searchLimits } = usePage<MastodonPageProps>().props;

const {
    form,
    loading,
    error,
    result,
    panelCollapsed,
    canRun,
    canUseReportActions,
    limitMax,
    clampLimit,
    clampPages,
    pagesMax,
    runAnalytics,
    openReport,
    downloadReport,
    initializeFromRepeatQuery,
} = useSocialAnalytics<MastodonAnalyticsPayload>(
    {
        summaryUrl: summary.url(),
        reportUrl: report.url,
        locale,
        failureMessage: () => t('mastodon.analytics.errors.requestFailed'),
    },
    searchLimits
);

onMounted(initializeFromRepeatQuery);

const accountProfile = computed(() =>
    result.value?.meta.mode === 'account' && result.value.profile
        ? (result.value.profile as MastodonAccount)
        : null
);
const hashtagProfile = computed(() =>
    result.value?.meta.mode === 'hashtag' && result.value.profile
        ? (result.value.profile as MastodonHashtag)
        : null
);

const { formatNumber: fmt, formatDate } = useLocaleFormatters(locale);

const primaryMetrics = computed(() =>
    result.value
        ? [
              {
                  title: t('mastodon.analytics.metrics.posts'),
                  value: fmt(result.value.summary.postsCount),
              },
              {
                  title: t('mastodon.analytics.metrics.accounts'),
                  value: fmt(result.value.summary.uniqueAccountsCount),
              },
              {
                  title: t('mastodon.analytics.metrics.instances'),
                  value: fmt(result.value.summary.uniqueInstancesCount),
              },
              {
                  title: t('mastodon.analytics.metrics.languages'),
                  value: fmt(result.value.summary.uniqueLanguagesCount),
              },
              {
                  title: t('mastodon.analytics.metrics.mediaPosts'),
                  value: fmt(result.value.summary.postsWithMediaCount),
              },
              {
                  title: t('mastodon.analytics.metrics.linkPosts'),
                  value: fmt(result.value.summary.postsWithLinksCount),
              },
          ]
        : []
);

const engagementMetrics = computed(() =>
    result.value
        ? [
              {
                  title: t('mastodon.analytics.metrics.replyPosts'),
                  value: fmt(result.value.summary.replyPostsCount),
              },
              {
                  title: t('mastodon.analytics.metrics.boostPosts'),
                  value: fmt(result.value.summary.boostPostsCount),
              },
              {
                  title: t('mastodon.analytics.metrics.sensitivePosts'),
                  value: fmt(result.value.summary.sensitivePostsCount),
              },
              {
                  title: t('mastodon.analytics.metrics.repliesTotal'),
                  value: fmt(result.value.summary.totalReplies),
              },
              {
                  title: t('mastodon.analytics.metrics.reblogsTotal'),
                  value: fmt(result.value.summary.totalReblogs),
              },
              {
                  title: t('mastodon.analytics.metrics.favouritesTotal'),
                  value: fmt(result.value.summary.totalFavourites),
              },
          ]
        : []
);

const { sampleItems, topDomains, topTags, topLanguages } = useSocialBreakdown(
    'mastodon',
    result
);

const timelineItems = computed(() => [
    {
        key: 'posts',
        label: t('mastodon.analytics.metrics.posts'),
        value: '',
    },
    {
        key: 'postsWithMedia',
        label: t('mastodon.analytics.metrics.mediaPosts'),
        value: '',
    },
    {
        key: 'postsWithLinks',
        label: t('mastodon.analytics.metrics.linkPosts'),
        value: '',
    },
    { key: 'replies', label: t('mastodon.metrics.replies'), value: '' },
    { key: 'reblogs', label: t('mastodon.metrics.reblogs'), value: '' },
    {
        key: 'favourites',
        label: t('mastodon.metrics.favourites'),
        value: '',
    },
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
                { key: 'reblogs', value: point.reblogs },
                { key: 'favourites', value: point.favourites },
            ],
        })) ?? []
);

const topAccounts = computed(
    () =>
        result.value?.topAccounts.map((account) => ({
            key: account.id,
            title: account.displayName || account.username,
            subtitle: `@${account.acct}`,
            caption: t('mastodon.analytics.usesInSample'),
            value: account.count,
        })) ?? []
);

const topMentions = computed(
    () =>
        result.value?.topMentions.map((mention) => ({
            key: mention.acct,
            title: `@${mention.acct}`,
            caption: t('mastodon.analytics.mentionsInSample'),
            value: mention.count,
            link: mention.url,
            linkLabel: t('mastodon.common.openProfile'),
        })) ?? []
);

const hashtagProfileStats = computed(() =>
    hashtagProfile.value
        ? [
              {
                  label: t('mastodon.metrics.historyPoints'),
                  value: hashtagProfile.value.history.length,
              },
              {
                  label: t('mastodon.metrics.uses'),
                  value: hashtagProfile.value.history[0]?.uses ?? 0,
              },
          ]
        : []
);
</script>

<template>
    <SocialAnalyticsControls
        v-model="form"
        v-model:collapsed="panelCollapsed"
        source="mastodon"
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
                :title="t('mastodon.analytics.empty.title')"
                :description="t('mastodon.analytics.empty.description')"
                :action-label="t('mastodon.analytics.refresh')"
                :loading-label="t('mastodon.analytics.loading')"
                :loading="loading"
                :disabled="!canRun"
                @action="runAnalytics"
            />

            <template v-else>
                <SectionCard
                    v-if="accountProfile"
                    :title="t('mastodon.analytics.accountProfile')"
                >
                    <MastodonAccountCard
                        :account="accountProfile"
                        :format-date="formatDate"
                    />
                </SectionCard>

                <SectionCard
                    v-if="hashtagProfile"
                    :title="t('mastodon.analytics.hashtagProfile')"
                >
                    <HashtagProfileCard
                        :name="hashtagProfile.name"
                        :url="hashtagProfile.url"
                        :open-label="t('mastodon.common.openTag')"
                        :stats="hashtagProfileStats"
                        :history="hashtagProfile.history"
                        :uses-label="t('mastodon.metrics.uses')"
                        :accounts-label="t('mastodon.metrics.accounts')"
                    />
                </SectionCard>

                <AnalyticsMetricGrid
                    :items="primaryMetrics"
                    grid-class="sm:grid-cols-2 xl:grid-cols-6"
                />

                <AnalyticsMetricGrid
                    :items="engagementMetrics"
                    grid-class="sm:grid-cols-2 xl:grid-cols-6"
                />

                <AnalyticsSampleGrid
                    :title="t('mastodon.analytics.sample')"
                    :items="sampleItems"
                />

                <section class="grid gap-4 xl:grid-cols-2">
                    <AnalyticsTimelineSection
                        :title="t('mastodon.analytics.timeline')"
                        :items="timelineItems"
                        :points="timelinePoints"
                        :empty-text="t('mastodon.analytics.noTimeline')"
                    />

                    <AnalyticsListSection
                        :title="t('mastodon.analytics.topPosts')"
                        :has-items="result.topPosts.length > 0"
                        :empty-text="t('mastodon.analytics.noTopPosts')"
                    >
                        <MastodonStatusCard
                            v-for="status in result.topPosts"
                            :key="status.id"
                            :status="status"
                            :format-date="formatDate"
                            compact
                        />
                    </AnalyticsListSection>
                </section>

                <section class="grid gap-4 xl:grid-cols-2">
                    <AnalyticsChipSection
                        :title="t('mastodon.analytics.topDomains')"
                        :items="topDomains"
                        :empty-text="t('mastodon.analytics.noDomains')"
                    />

                    <AnalyticsChipSection
                        :title="t('mastodon.analytics.topTags')"
                        :items="topTags"
                        :empty-text="t('mastodon.analytics.noTags')"
                    />
                </section>

                <section class="grid gap-4 xl:grid-cols-3">
                    <AnalyticsRankSection
                        :title="t('mastodon.analytics.topAccounts')"
                        :items="topAccounts"
                        :empty-text="t('mastodon.analytics.noAccounts')"
                    />

                    <AnalyticsRankSection
                        :title="t('mastodon.analytics.topMentions')"
                        :items="topMentions"
                        :empty-text="t('mastodon.analytics.noMentions')"
                    />

                    <AnalyticsRankSection
                        :title="t('mastodon.analytics.topLanguages')"
                        :items="topLanguages"
                        :empty-text="t('mastodon.analytics.noLanguages')"
                    />
                </section>
            </template>
        </div>
    </IntelResultPanel>
</template>
