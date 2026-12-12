import { afterEach, expect, it, vi } from 'vitest';
import { useSocialAnalytics } from '@/composables/useSocialAnalytics';
import { useBlueskyAnalytics } from '@/pages/bluesky/composables/useBlueskyAnalytics';
import { report, summary } from '@/routes/mastodon/analytics';

const request = vi.hoisted(() => vi.fn());
vi.mock('@/lib/api', () => ({
    apiRequest: request,
    resolveApiErrorMessage: (message: string) => message,
}));

afterEach(() => {
    vi.unstubAllGlobals();
    vi.resetAllMocks();
});

it.each(['bluesky', 'mastodon'])(
    'opens the displayed %s report even when the form changes or a refresh fails',
    async (module) => {
        const open = vi.fn();
        vi.stubGlobal('window', {
            open,
            location: {
                search: '?tab=analytics&target=music&mode=hashtag&limit=99&pages=4&resolve=false&dateFrom=2026-04-01&dateTo=2026-04-03',
            },
        });
        const locale = { value: 'en' };
        const limits = { default: 3, max: 6 };
        const state =
            module === 'bluesky'
                ? useBlueskyAnalytics((key) => key, locale, limits)
                : useSocialAnalytics(
                      {
                          summaryUrl: summary.url(),
                          reportUrl: report.url,
                          locale,
                          failureMessage: () => 'failed',
                      },
                      limits
                  );
        state.initializeFromRepeatQuery();
        state.openReport();
        expect(open).not.toHaveBeenCalled();
        request.mockResolvedValueOnce({
            ok: true,
            data: { meta: { mode: 'hashtag' } },
        });
        const pending = state.runAnalytics();
        Object.assign(state.form.value, {
            mode: 'account',
            target: '',
            limit: 1,
            pages: 1,
            dateFrom: '',
            dateTo: '',
            resolve: true,
        });
        await pending;
        expect(state.canUseReportActions.value).toBe(true);
        locale.value = 'ru';
        state.openReport();
        state.form.value.target = 'second';
        request.mockResolvedValueOnce({ ok: false, message: 'Failed' });
        const retry = state.runAnalytics();
        state.downloadReport();
        expect(open).toHaveBeenCalledTimes(1);
        await retry;
        expect(state.error.value).toBe('Failed');
        state.downloadReport();
        const expected = {
            target: 'music',
            mode: 'hashtag',
            limit: '6',
            pages: '4',
            resolve: 'false',
            dateFrom: '2026-04-01',
            dateTo: '2026-04-03',
            locale: 'ru',
        };
        expect(request.mock.calls[0][0]).toBe(
            '/' + module + '/analytics/summary'
        );
        expect(open).toHaveBeenCalledTimes(2);

        for (const [index, [url]] of open.mock.calls.entries()) {
            const reportUrl = new URL(url, 'https://example.org');
            expect(reportUrl.pathname).toBe('/' + module + '/analytics/report');
            expect(Object.fromEntries(reportUrl.searchParams)).toEqual(
                index === 0 ? expected : { ...expected, download: '1' }
            );
        }
    }
);
