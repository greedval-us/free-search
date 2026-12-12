import { expect, it, vi } from 'vitest';
import { useMastodonSearch } from './useMastodonSearch';

const request = vi.hoisted(() => vi.fn());
vi.mock('@/lib/api', () => ({ apiRequest: request }));

it('sends the configured Mastodon type and limit, while allowing explicit changes up to the maximum', async () => {
    request.mockResolvedValue({
        ok: true,
        data: { statuses: [], accounts: [], hashtags: [] },
    });
    const search = useMastodonSearch(
        (key) => key,
        { value: 'en' },
        {
            searchLimits: { default: 3, max: 7 },
            searchDefaults: { type: 'accounts' },
        }
    );

    search.form.value.q = 'news';
    await search.runSearch();
    expect(request.mock.calls[0][1].query).toMatchObject({
        q: 'news',
        type: 'accounts',
        limit: 3,
    });
    expect(search.limitMax).toBe(7);

    search.form.value.type = 'hashtags';
    search.form.value.limit = 99;
    await search.runSearch();
    expect(request.mock.calls[1][1].query).toMatchObject({
        type: 'hashtags',
        limit: 7,
    });
});
