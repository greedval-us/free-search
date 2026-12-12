import type { ComputedRef } from 'vue';
import { computed, shallowRef, watch } from 'vue';

type Series = {
    key: string;
    label: string;
    color: string;
    values: number[];
};

export const useTelegramLineChart = (
    series: ComputedRef<Series[]>,
    padding: { top: number; right: number; bottom: number; left: number },
    hoverCardWidth: number
) => {
    const chartWidth = 920;
    const chartHeight = 280;
    const chartInnerWidth = chartWidth - padding.left - padding.right;
    const chartInnerHeight = chartHeight - padding.top - padding.bottom;
    const hoveredIndex = shallowRef<number | null>(null);
    const hidden = shallowRef(new Set<string>());
    const visible = computed(() =>
        series.value.filter((item) => !hidden.value.has(item.key))
    );
    const toggleSeries = (key: string) => {
        const next = new Set(hidden.value);

        if (!next.delete(key) && visible.value.length > 1) {
            next.add(key);
        }

        hidden.value = next;
    };

    watch(series, () => {
        hoveredIndex.value = null;

        if (!visible.value.length) {
            hidden.value = new Set();
        }
    });

    const chartMax = computed(() =>
        Math.max(1, ...visible.value.flatMap((item) => item.values))
    );
    const count = computed(() => series.value[0]?.values.length ?? 0);
    const step = computed(() =>
        count.value > 1 ? chartInnerWidth / (count.value - 1) : 0
    );
    const xForIndex = (index: number) => padding.left + step.value * index;
    const hoverZone = (index: number) => {
        if (count.value <= 1) {
            return { x: padding.left, width: chartInnerWidth };
        }

        const x = Math.max(padding.left, xForIndex(index) - step.value / 2);
        const end = Math.min(
            chartWidth - padding.right,
            xForIndex(index) + step.value / 2
        );

        return { x, width: end - x };
    };

    const displayedSeries = computed(() =>
        visible.value.map((item) => {
            const dots = item.values.map((value, index) => ({
                x: xForIndex(index),
                y:
                    padding.top +
                    chartInnerHeight * (1 - value / chartMax.value),
            }));
            const path = dots
                .map(
                    ({ x, y }, index) =>
                        `${index === 0 ? 'M' : 'L'} ${x.toFixed(2)} ${y.toFixed(2)}`
                )
                .join(' ');

            return { key: item.key, color: item.color, path, dots };
        })
    );

    const hoverEntries = computed(() => {
        const index = hoveredIndex.value;

        if (index === null) {
            return [];
        }

        return visible.value.map(({ key, label, color, values }) => ({
            key,
            label,
            color,
            value: values[index] ?? 0,
        }));
    });
    const hoverX = computed(() => xForIndex(hoveredIndex.value ?? 0));
    const hoverCardX = computed(() =>
        Math.max(
            padding.left,
            Math.min(
                hoverX.value - hoverCardWidth / 2,
                chartWidth - padding.right - hoverCardWidth
            )
        )
    );

    return {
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
        hoverX,
        hoverCardX,
    };
};
