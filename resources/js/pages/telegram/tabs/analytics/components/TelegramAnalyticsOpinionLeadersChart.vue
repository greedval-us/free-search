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
    leaders: TelegramAnalyticsSummary['summary']['opinionLeaders'];
    daily: TelegramAnalyticsSummary['summary']['opinionLeadersDaily'];
}>();
const colors = [
    '#38bdf8',
    '#22c55e',
    '#f97316',
    '#eab308',
    '#ec4899',
    '#a78bfa',
    '#14b8a6',
    '#ef4444',
];

const dayAxis = computed(() =>
    Array.from(
        new Map(
            props.daily.map(({ dayKey, dayLabel }) => [
                dayKey,
                { dayKey, dayLabel },
            ])
        ).values()
    )
);
const series = computed(() => {
    const scores = new Map<string, Map<string, number>>();

    for (const row of props.daily) {
        const days = scores.get(row.authorKey) ?? new Map<string, number>();
        days.set(row.dayKey, Number(row.score) || 0);
        scores.set(row.authorKey, days);
    }

    return props.leaders.map((leader, index) => ({
        key: leader.authorKey,
        label: (leader.authorLabel || `ID ${leader.authorId ?? '-'}`).trim(),
        color: colors[index % colors.length],
        values: dayAxis.value.map(
            (day) => scores.get(leader.authorKey)?.get(day.dayKey) ?? 0
        ),
    }));
});
const chartPadding = { top: 24, right: 24, bottom: 58, left: 20 };
const hoverCardWidth = 250;
const {
    chartWidth,
    chartHeight,
    chartInnerHeight,
    displayedSeries,
    hidden,
    toggleSeries,
    xForIndex,
    hoverZone,
    hoveredIndex,
    hoverEntries,
    hoverCardX,
    hoverX,
} = useTelegramLineChart(series, chartPadding, hoverCardWidth);
const rankedEntries = computed(() =>
    [...hoverEntries.value].sort((a, b) => b.value - a.value)
);
const hoverCardHeight = computed(() => 36 + hoverEntries.value.length * 16);
const hoverDayLabel = computed(() =>
    hoveredIndex.value === null
        ? ''
        : (dayAxis.value[hoveredIndex.value]?.dayLabel ?? '')
);
</script>

<template>
    <article class="intel-panel-strong">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold">
                    {{ t('telegram.analytics.charts.opinionLeaders') }}
                </h3>
                <p class="text-xs text-muted-foreground">
                    {{ t('telegram.analytics.charts.opinionLeadersHint') }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <HelpTooltip
                    :label="t('telegram.analytics.help.label')"
                    :text="t('telegram.analytics.help.opinionLeaders')"
                    width-class="w-64"
                    align="right"
                />
                <span
                    class="rounded-full border border-border px-2 py-1 text-xs text-muted-foreground"
                >
                    {{ leaders.length }}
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
                :aria-label="t('telegram.analytics.charts.opinionLeaders')"
            >
                <g stroke="currentColor" stroke-opacity="0.08">
                    <line
                        :x1="chartPadding.left"
                        :y1="chartPadding.top"
                        :x2="chartPadding.left"
                        :y2="chartHeight - chartPadding.bottom"
                    />
                    <line
                        :x1="chartPadding.left"
                        :y1="chartHeight - chartPadding.bottom"
                        :x2="chartWidth - chartPadding.right"
                        :y2="chartHeight - chartPadding.bottom"
                    />
                </g>

                <g stroke-linecap="round" stroke-linejoin="round">
                    <path
                        v-for="item in displayedSeries"
                        :key="item.key"
                        :d="item.path"
                        fill="none"
                        :stroke="item.color"
                        stroke-width="3"
                    />
                    <g
                        v-for="item in displayedSeries"
                        :key="`${item.key}-dots`"
                    >
                        <circle
                            v-for="(dot, index) in item.dots"
                            :key="`${item.key}-${index}`"
                            :cx="dot.x"
                            :cy="dot.y"
                            r="4"
                            :fill="item.color"
                        />
                    </g>
                </g>

                <g>
                    <rect
                        v-for="(day, index) in dayAxis"
                        :key="`leader-zone-${day.dayKey}`"
                        :x="hoverZone(index).x"
                        :y="chartPadding.top"
                        :width="hoverZone(index).width"
                        :height="chartInnerHeight"
                        fill="transparent"
                        @mouseenter="hoveredIndex = index"
                        @mouseleave="hoveredIndex = null"
                    />
                </g>

                <g v-if="hoveredIndex !== null">
                    <line
                        :x1="hoverX"
                        :y1="chartPadding.top"
                        :x2="hoverX"
                        :y2="chartHeight - chartPadding.bottom"
                        stroke="#38bdf8"
                        stroke-opacity="0.55"
                        stroke-dasharray="4 4"
                    />
                    <rect
                        :x="hoverCardX"
                        :y="chartPadding.top + 10"
                        :width="hoverCardWidth"
                        :height="hoverCardHeight"
                        rx="8"
                        fill="#0f172a"
                        fill-opacity="0.94"
                    />
                    <text
                        :x="hoverCardX + 10"
                        :y="chartPadding.top + 26"
                        fill="#e2e8f0"
                        class="text-[11px] font-semibold"
                    >
                        {{ hoverDayLabel }}
                    </text>
                    <g
                        v-for="(entry, row) in rankedEntries"
                        :key="`leader-tooltip-${entry.key}`"
                    >
                        <circle
                            :cx="hoverCardX + 12"
                            :cy="chartPadding.top + 39 + row * 16"
                            r="3"
                            :fill="entry.color"
                        />
                        <text
                            :x="hoverCardX + 20"
                            :y="chartPadding.top + 42 + row * 16"
                            fill="#cbd5e1"
                            class="text-[10px]"
                        >
                            {{ entry.label }}:
                            {{ formatNumber(entry.value) }}
                        </text>
                    </g>
                </g>

                <g>
                    <text
                        v-for="(day, index) in dayAxis"
                        :key="`leader-label-${day.dayKey}`"
                        :x="xForIndex(index)"
                        :y="chartHeight - 12"
                        text-anchor="middle"
                        class="fill-muted-foreground text-[11px]"
                    >
                        {{ day.dayLabel }}
                    </text>
                </g>
            </svg>
        </div>

        <div class="mt-4 grid gap-2 md:grid-cols-2 xl:grid-cols-3">
            <button
                v-for="item in series"
                :key="`leader-legend-${item.key}`"
                type="button"
                class="cursor-pointer rounded-md border px-3 py-2 text-left text-xs transition"
                :class="
                    hidden.has(item.key)
                        ? 'border-border/70 bg-background/40 text-muted-foreground'
                        : 'border-border/70 bg-background/70 text-foreground hover:bg-accent/60'
                "
                @click="toggleSeries(item.key)"
            >
                <span class="inline-flex items-center gap-2 font-medium">
                    <span
                        class="inline-block h-2.5 w-2.5 rounded-full"
                        :style="{
                            backgroundColor: item.color,
                            opacity: hidden.has(item.key) ? 0.35 : 1,
                        }"
                    />
                    {{ item.label }}
                </span>
            </button>
        </div>
    </article>
</template>
