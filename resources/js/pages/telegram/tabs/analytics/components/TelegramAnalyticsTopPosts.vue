<script setup lang="ts">
import HelpTooltip from '@/components/ui/HelpTooltip.vue';
import { useI18n } from '@/composables/useI18n';
import { useLocaleFormatters } from '@/composables/useLocaleFormatters';
import { telegramMediaLabel } from '../../../media-label';
import type { TelegramAnalyticsSummary } from '../../../types';

defineProps<{
    posts: TelegramAnalyticsSummary['summary']['topPosts'];
}>();

const { t, locale } = useI18n();

const formatNumber = (value: number | null | undefined) => {
    const numeric = Number(value);

    return new Intl.NumberFormat(locale.value).format(
        Number.isFinite(numeric) ? numeric : 0
    );
};

const { formatUnixDate: formatDate } = useLocaleFormatters(locale);
</script>

<template>
    <article class="intel-panel-strong">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold">
                    {{ t('telegram.analytics.charts.topPosts') }}
                </h3>
                <p class="text-xs text-muted-foreground">
                    {{ t('telegram.analytics.charts.topPostsHint') }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <HelpTooltip
                    :label="t('telegram.analytics.help.label')"
                    :text="t('telegram.analytics.help.topPosts')"
                />
                <span
                    class="rounded-full border border-border px-2 py-1 text-xs text-muted-foreground"
                >
                    {{ posts.length }}
                </span>
            </div>
        </div>

        <div class="mt-4 grid gap-3">
            <article
                v-for="(post, index) in posts"
                :key="post.id"
                class="rounded-xl border border-border/70 bg-background/75 p-4"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 space-y-2">
                        <div
                            class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                        >
                            <span>#{{ index + 1 }}</span>
                            <span>{{ formatDate(post.date) }}</span>
                            <span v-if="post.mediaType || post.mediaLabel">{{
                                telegramMediaLabel(
                                    t,
                                    post.mediaType,
                                    post.mediaLabel
                                )
                            }}</span>
                        </div>
                        <p class="line-clamp-3 text-sm leading-relaxed">
                            {{
                                post.message ||
                                t('telegram.analytics.emptyPost')
                            }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span
                            class="rounded-full border border-border px-2 py-1"
                            >{{ t('telegram.analytics.stats.views') }}:
                            {{ formatNumber(post.views) }}</span
                        >
                        <span
                            class="rounded-full border border-border px-2 py-1"
                            >{{ t('telegram.analytics.stats.forwards') }}:
                            {{ formatNumber(post.forwards) }}</span
                        >
                        <span
                            class="rounded-full border border-border px-2 py-1"
                            >{{ t('telegram.analytics.stats.replies') }}:
                            {{ formatNumber(post.replies) }}</span
                        >
                        <span
                            class="rounded-full border border-border px-2 py-1"
                            >{{ t('telegram.analytics.stats.reactions') }}:
                            {{ formatNumber(post.reactions) }}</span
                        >
                        <span
                            class="rounded-full border border-primary/40 bg-primary/10 px-2 py-1 text-primary"
                        >
                            {{ t('telegram.analytics.score') }}:
                            {{ formatNumber(post.score) }}
                        </span>
                        <a
                            v-if="post.telegramUrl"
                            :href="post.telegramUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="cursor-pointer rounded-full border border-input px-2 py-1 text-foreground hover:bg-accent"
                        >
                            {{ t('telegram.analytics.openTelegram') }}
                        </a>
                    </div>
                </div>
            </article>
        </div>
    </article>
</template>
