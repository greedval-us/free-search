import { describe, expect, it } from 'vitest';
import { computed, nextTick, shallowRef } from 'vue';
import { useTelegramLineChart } from './useTelegramLineChart';

const padding = { top: 24, right: 20, bottom: 42, left: 20 };
const series = (key: string, values: number[]) => ({
    key,
    label: key,
    color: 'red',
    values,
});

describe('Telegram analytics charts', () => {
    it('rescales to visible series and keeps one series enabled', () => {
        const chart = useTelegramLineChart(
            computed(() => [
                series('views', [100, 200]),
                series('messages', [2, 1]),
            ]),
            padding,
            206
        );
        expect(chart.chartMax.value).toBe(200);
        chart.toggleSeries('views');
        chart.toggleSeries('messages');
        expect(chart.chartMax.value).toBe(2);
        expect(chart.displayedSeries.value).toHaveLength(1);
        expect(chart.displayedSeries.value[0].dots[0].y).toBe(padding.top);
        chart.hoveredIndex.value = 1;
        expect(chart.hoverEntries.value).toMatchObject([
            { key: 'messages', value: 1 },
        ]);
        expect(chart.hoverCardX.value + 206).toBe(
            chart.chartWidth - padding.right
        );
    });

    it('resets a stale hover and handles a single bucket on a new report', async () => {
        const source = shallowRef([series('a', [0, 1]), series('b', [1, 2])]);
        const chart = useTelegramLineChart(
            computed(() => source.value),
            padding,
            250
        );
        chart.toggleSeries('b');
        chart.hoveredIndex.value = 1;
        source.value = [series('b', [0])];
        await nextTick();
        expect(chart.hoveredIndex.value).toBeNull();
        expect(chart.displayedSeries.value).toHaveLength(1);
        expect(chart.chartMax.value).toBe(1);
        expect(chart.hoverZone(0)).toEqual({
            x: padding.left,
            width: chart.chartWidth - padding.left - padding.right,
        });
    });
});
