import { afterEach, describe, expect, it, vi } from 'vitest';
import { useYouTubeAnalytics } from './useYouTubeAnalytics';

const request = vi.hoisted(() => vi.fn());
vi.mock('@/lib/api', () => ({ apiRequest: request }));

const limits = {
    periodDays: [2, 5, 9],
    defaultPeriodDays: 5,
    customRangeMaxDays: 3,
};
const analytics = (customRangeMaxDays = limits.customRangeMaxDays) =>
    useYouTubeAnalytics(
        (key, replacements) => [key, replacements?.days].join(' '),
        { value: 'en' },
        { ...limits, customRangeMaxDays }
    );

describe('YouTube analytics settings', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('keeps the channel snapshot when switching modes and updates it after a successful video analysis', async () => {
        const open = vi.fn();
        vi.stubGlobal('window', { open });
        const state = analytics();
        request.mockResolvedValue({ ok: true, data: {} });
        Object.assign(state.form.value, {
            channelId: ' @channel ',
            dateFrom: '2026-03-01',
            dateTo: '2026-03-03',
        });
        const pending = state.runAnalytics();
        state.form.value.mode = 'video';
        state.applyPreset(2);
        await pending;
        expect(state.canUseReportActions.value).toBe(true);
        state.openReport();
        state.form.value.videoId = ' test-video ';
        await state.runAnalytics();
        state.form.value.videoId = 'other';
        state.downloadReport();

        expect(open.mock.calls.map(([url]) => url)).toEqual([
            '/youtube/analytics/report?mode=channel&channelId=%40channel&periodDays=5&dateFrom=2026-03-01&dateTo=2026-03-03&locale=en',
            '/youtube/analytics/report?mode=video&videoId=test-video&locale=en&download=1',
        ]);
    });

    it.each([
        [9, 9],
        [7, 5],
    ])(
        'restores only enabled periods from a repeat query (%i)',
        (period, expected) => {
            vi.stubGlobal('window', {
                location: { search: '?tab=analytics&periodDays=' + period },
            });
            const state = analytics();
            state.initializeFromRepeatQuery();
            expect(state.form.value.periodDays).toBe(expected);
        }
    );

    it('includes both boundary dates in the configured range and rejects longer ranges', async () => {
        const state = analytics();
        state.form.value.dateFrom = '2025-03-08';
        state.form.value.dateTo = '2025-03-10';
        expect(state.dateLimits.value.fromMin).toBe('2025-03-08');
        expect(state.dateLimits.value.toMax).toBe('2025-03-10');
        expect(state.customPeriodTooLong.value).toBe(false);
        state.form.value.dateTo = '2025-03-11';
        expect(state.customPeriodTooLong.value).toBe(true);
        await state.runAnalytics();
        expect(state.error.value).toBe(
            'youtube.analytics.customPeriodTooLong 3'
        );
    });

    it('accepts a custom range longer than seven days when enabled', () => {
        const state = analytics(10);
        state.form.value.dateFrom = '2025-01-29';
        state.form.value.dateTo = '2025-02-07';
        expect(state.dateLimits.value.toMax).toBe('2025-02-07');
        expect(state.customPeriodTooLong.value).toBe(false);
    });
});
