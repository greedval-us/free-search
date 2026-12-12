<script setup lang="ts">
import { computed } from 'vue';
import HelpTooltip from '@/components/ui/HelpTooltip.vue';
import { useI18n } from '@/composables/useI18n';
import { useLocaleFormatters } from '@/composables/useLocaleFormatters';
import { useTelegramLineChart } from '../../../composables/useTelegramLineChart';
import type { TelegramAnalyticsSummary } from '../../../types';

const { t, locale } = useI18n();
const { formatNumber } = useLocaleFormatters(locale);

const props = defineProps<{
    totalMessages: number;
    timeline: TelegramAnalyticsSummary['summary']['timeline'];
}>();
const metrics = [
    { key: 'messages', color: '#38bdf8' },
    { key: 'views', color: '#f97316' },
    { key: 'interactions', color: '#22c55e' },
] as const;
const trendSeries = computed(() =>
    metrics.map(({ key, color }) => ({
        key,
        color,
        label: t(`telegram.analytics.charts.${key}`),
        values: props.timeline.map((bucket) => bucket[key]),
    }))
);

const padding = { top: 24, right: 20, bottom: 42, left: 20 };
const hoverCardWidth = 206;
const {
    chartWidth,
    chartHeight,
    chartInnerHeight,
    chartMax,
    displayedSeries,
    hidden,
    toggleSeries,
    xForIndex,
    hoverZone,
    hoveredIndex,
    hoverEntries,
    hoverCardX,
} = useTelegramLineChart(trendSeries, padding, hoverCardWidth);
const hoveredBucket = computed(() =>
    hoveredIndex.value === null ? null : props.timeline[hoveredIndex.value]
);
const hoverCardHeight = computed(() => 38 + hoverEntries.value.length * 16);
const hoverCardY = padding.top + 10;
const yTicks = computed(() =>
    [1, 0.75, 0.5, 0.25, 0].map((ratio) => ({
        y: padding.top + chartInnerHeight * (1 - ratio),
        value: Math.round(chartMax.value * ratio),
    }))
);
</script>

<template>
    <article class="intel-panel-strong">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold">
                    {{ t('telegram.analytics.charts.activity') }}
                </h3>
                <p class="text-xs text-muted-foreground">
                    {{ t('telegram.analytics.charts.activityHint') }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <HelpTooltip
                    :label="t('telegram.analytics.help.label')"
                    :text="t('telegram.analytics.help.activity')"
                    width-class="w-64"
                    align="right"
                />
                <span
                    class="rounded-full border border-border px-2 py-1 text-xs text-muted-foreground"
                >
                    {{ totalMessages }}
                    {{ t('telegram.analytics.stats.messagesShort') }}
                </span>
            </div>
        </div>

        <div
            class="mt-4 overflow-hidden rounded-lg border border-border/70 bg-background/80 p-3"
        >
            <svg
                :viewBox="`0 0 ${chartWidth} ${chartHeight}`"
                class="h-auto w-full"
                role="img"
                :aria-label="t('telegram.analytics.charts.activity')"
            >
                <g stroke="currentColor" stroke-opacity="0.08">
                    <line
                        v-for="tick in yTicks"
                        :key="`grid-${tick.value}-${tick.y}`"
                        :x1="padding.left"
                        :y1="tick.y"
                        :x2="chartWidth - padding.right"
                        :y2="tick.y"
                    />
                    <line
                        :x1="padding.left"
                        :y1="padding.top"
                        :x2="padding.left"
                        :y2="chartHeight - padding.bottom"
                    />
                </g>

                <g
                    v-if="timeline.length > 0"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <path
                        v-for="series in displayedSeries"
                        :key="series.key"
                        :d="series.path"
                        fill="none"
                        :stroke="series.color"
                        stroke-width="3"
                    />
                    <g
                        v-for="series in displayedSeries"
                        :key="`${series.key}-dots`"
                    >
                        <circle
                            v-for="dot in series.dots"
                            :key="`${series.key}-${dot.x}`"
                            :cx="dot.x"
                            :cy="dot.y"
                            r="3.5"
                            :fill="series.color"
                        />
                    </g>
                </g>

                <g v-if="timeline.length > 0">
                    <rect
                        v-for="(bucket, index) in timeline"
                        :key="`hover-zone-${bucket.key}`"
                        :x="hoverZone(index).x"
                        :y="padding.top"
                        :width="hoverZone(index).width"
                        :height="chartInnerHeight"
                        fill="transparent"
                        @mouseenter="hoveredIndex = index"
                        @mouseleave="hoveredIndex = null"
                    />
                </g>

                <g v-if="hoveredBucket && hoveredIndex !== null">
                    <line
                        :x1="xForIndex(hoveredIndex)"
                        :y1="padding.top"
                        :x2="xForIndex(hoveredIndex)"
                        :y2="chartHeight - padding.bottom"
                        stroke="#38bdf8"
                        stroke-opacity="0.55"
                        stroke-dasharray="4 4"
                    />

                    <rect
                        :x="hoverCardX"
                        :y="hoverCardY"
                        :width="hoverCardWidth"
                        :height="hoverCardHeight"
                        rx="8"
                        fill="#0f172a"
                        fill-opacity="0.94"
                    />

                    <text
                        :x="hoverCardX + 10"
                        :y="hoverCardY + 16"
                        fill="#e2e8f0"
                        class="text-[11px] font-semibold"
                    >
                        {{ hoveredBucket.label }}
                    </text>

                    <g
                        v-for="(entry, row) in hoverEntries"
                        :key="`tooltip-${entry.key}`"
                    >
                        <circle
                            :cx="hoverCardX + 12"
                            :cy="hoverCardY + 29 + row * 16"
                            r="3"
                            :fill="entry.color"
                        />
                        <text
                            :x="hoverCardX + 20"
                            :y="hoverCardY + 32 + row * 16"
                            fill="#cbd5e1"
                            class="text-[10px]"
                        >
                            {{ entry.label }}:
                            {{ formatNumber(entry.value) }}
                        </text>
                    </g>
                </g>

                <g v-if="timeline.length > 0">
                    <text
                        v-for="(bucket, index) in timeline"
                        :key="bucket.key"
                        :x="xForIndex(index)"
                        :y="chartHeight - 12"
                        text-anchor="middle"
                        class="fill-muted-foreground text-[11px]"
                    >
                        {{ bucket.label }}
                    </text>
                </g>

                <g>
                    <text
                        v-for="tick in yTicks"
                        :key="`tick-${tick.value}-${tick.y}`"
                        :x="chartWidth - padding.right + 2"
                        :y="tick.y + 4"
                        class="fill-muted-foreground text-[10px]"
                    >
                        {{ formatNumber(tick.value) }}
                    </text>
                </g>
            </svg>
        </div>

        <div class="mt-4 grid gap-2 md:grid-cols-3">
            <button
                v-for="series in trendSeries"
                :key="series.key"
                type="button"
                class="rounded-lg border px-3 py-2 text-left transition"
                :class="
                    !hidden.has(series.key)
                        ? 'cursor-pointer border-border/70 bg-background/80 hover:bg-accent/50'
                        : 'cursor-pointer border-border/40 bg-background/40 opacity-55 hover:opacity-80'
                "
                @click="toggleSeries(series.key)"
            >
                <p
                    class="text-[11px] tracking-wide text-muted-foreground uppercase"
                >
                    {{ series.label }}
                </p>
                <p class="mt-1 text-sm font-semibold">
                    {{
                        formatNumber(
                            series.values.reduce((acc, value) => acc + value, 0)
                        )
                    }}
                </p>
            </button>
        </div>
    </article>
</template>
