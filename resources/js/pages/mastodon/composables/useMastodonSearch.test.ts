import { expect, it, vi } from 'vitest';
import { useMastodonSearch } from './useMastodonSearch';

const request = vi.hoisted(() => vi.fn());
vi.mock('@/lib/api', () => ({
    apiRequest: request,
    resolveApiErrorMessage: (message: string) => message,
}));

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

it('summarizes the unique posts loaded for the current hashtag and clears the card on a fresh search', async () => {
    request.mockReset();
    const search = useMastodonSearch(
        (key) => key,
        { value: 'en' },
        {
            searchLimits: { default: 3, max: 7 },
            searchDefaults: { type: 'hashtags' },
        }
    );
    const results = {
        ok: true,
        data: {
            statuses: [],
            accounts: [],
            hashtags: [{ name: 'news' }],
            pagination: { limit: 3 },
        },
    };
    const first = {
        id: '1',
        account: { id: 'a', instanceDomain: 'a.test' },
        hasMedia: true,
    };
    const second = { id: '2', account: first.account, hasLinks: true };
    const third = {
        id: '3',
        account: { id: 'b', instanceDomain: 'b.test' },
        hasLinks: true,
    };
    request
        .mockResolvedValueOnce(results)
        .mockResolvedValueOnce({
            ok: true,
            data: {
                statuses: [first, second],
                pagination: { hasMore: true, nextMaxId: '2' },
            },
        })
        .mockResolvedValueOnce({
            ok: true,
            data: {
                statuses: [second, third],
                pagination: { hasMore: false, nextMaxId: null },
            },
        })
        .mockResolvedValueOnce(results);
    search.form.value.q = 'news';
    await search.runSearch();
    const card = search.cards.value.hashtag('news');
    search.form.value.limit = 7;
    await card.timeline.toggle();
    await card.timeline.loadMore();
    expect(request.mock.calls[2][1].query).toEqual({ limit: 3, maxId: '2' });
    expect(card.timeline.items).toHaveLength(3);
    expect(card.summary).toMatchObject({
        uniqueAccountsCount: 2,
        uniqueInstancesCount: 2,
        instanceDomains: ['a.test', 'b.test'],
        postsWithMediaCount: 1,
        postsWithLinksCount: 2,
    });
    await search.runSearch();
    expect(search.cards.value.hashtag('news').timeline.items).toEqual([]);
    expect(search.cards.value.hashtag('news').timeline.open).toBe(false);
});
