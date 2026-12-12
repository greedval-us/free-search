import { beforeEach, describe, expect, it, vi } from 'vitest';
import { buildQueryString } from '@/lib/api/query';
import { BlueskySearchSort, BlueskySearchType } from '../types';
import { useBlueskyAnalytics } from './useBlueskyAnalytics';
import { useBlueskySearch } from './useBlueskySearch';

const request = vi.hoisted(() => vi.fn());
vi.mock('@/lib/api', () => ({
    apiRequest: request,
    resolveApiErrorMessage: (message: string) => message,
}));

const t = (key: string) => key;
const locale = { value: 'en' };
const limits = { default: 3, max: 6 };
const props = {
    searchLimits: limits,
    searchDefaults: {
        type: BlueskySearchType.All,
        sort: BlueskySearchSort.Top,
    },
};
const queryAt = (index: number) =>
    Object.fromEntries(
        new URLSearchParams(
            buildQueryString(request.mock.calls[index][1].query)
        )
    );

const page = (
    posts: string | null,
    actors: string | null,
    type = BlueskySearchType.All
) => ({
    ok: true,
    data: {
        posts: posts ? [{ id: posts }] : [],
        actors: actors ? [{ did: actors }] : [],
        meta: { type, limit: limits.default },
        pagination: {
            posts: { nextCursor: posts, hasMore: !!posts },
            actors: { nextCursor: actors, hasMore: !!actors },
        },
    },
});

describe('Bluesky pagination', () => {
    beforeEach(() => {
        request.mockReset();
    });

    it('keeps independent cursors and submitted filters when the form changes', async () => {
        request
            .mockResolvedValueOnce(page('p2', 'a2'))
            .mockResolvedValueOnce(page(null, 'a3'))
            .mockResolvedValueOnce(page(null, null));
        const search = useBlueskySearch(t, locale, props);
        Object.assign(search.form.value, {
            q: 'first',
            tag: 'news',
        });
        await search.runSearch();
        Object.assign(search.form.value, {
            q: 'second',
            type: BlueskySearchType.Posts,
            tag: '',
            limit: 5,
        });
        await search.runSearch(true);
        expect(search.hasMore.value).toBe(true);
        await search.runSearch(true);
        expect(search.hasMore.value).toBe(false);
        await search.runSearch(true);

        const submitted = {
            q: 'first',
            type: 'all',
            tag: 'news',
            limit: '3',
            sort: 'top',
        };
        expect(queryAt(0)).toEqual(submitted);
        expect(queryAt(1)).toEqual({
            ...submitted,
            postsCursor: 'p2',
            actorsCursor: 'a2',
        });
        expect(queryAt(2)).toEqual({ ...submitted, actorsCursor: 'a3' });
        expect(request).toHaveBeenCalledTimes(3);
        expect(search.result.value?.posts).toEqual([{ id: 'p2' }]);
        expect(search.result.value?.actors).toEqual([
            { did: 'a2' },
            { did: 'a3' },
        ]);
    });

    it('ignores a late append after a fresh search and keeps single-stream cursor compatibility', async () => {
        let finish!: (value: ReturnType<typeof page>) => void;
        const pending = new Promise<ReturnType<typeof page>>((resolve) => {
            finish = resolve;
        });
        request
            .mockResolvedValueOnce(page('p2', null, BlueskySearchType.Posts))
            .mockReturnValueOnce(pending)
            .mockResolvedValueOnce(page('new', null, BlueskySearchType.Posts));
        const search = useBlueskySearch(t, locale, props);
        search.form.value.type = BlueskySearchType.Posts;
        search.form.value.q = 'first';
        await search.runSearch();
        const append = search.runSearch(true);
        expect(queryAt(1).cursor).toBe('p2');
        search.form.value.q = 'second';
        await search.runSearch();
        finish(page('late', null, BlueskySearchType.Posts));
        await append;

        expect(queryAt(2)).not.toHaveProperty('cursor');
        expect(search.result.value?.posts).toEqual([{ id: 'new' }]);
        expect(search.loadingMore.value).toBe(false);
    });

    it('applies the configured limits to both search and analytics', () => {
        for (const tab of [
            useBlueskySearch(t, locale, props),
            useBlueskyAnalytics(t, locale, limits),
        ]) {
            expect(tab.form.value.limit).toBe(3);
            expect(tab.limitMax).toBe(6);
            tab.form.value.limit = 99;
            tab.clampLimit();
            expect(tab.form.value.limit).toBe(6);
        }
    });
});

it('preserves card state across append, loads independent actor lists, and resets on a fresh search', async () => {
    const first = page('p1', 'a1');
    const list = (did: string, nextCursor: string | null) => ({
        ok: true,
        data: {
            items: [{ did }],
            pagination: { hasMore: !!nextCursor, nextCursor },
        },
    });
    request
        .mockReset()
        .mockResolvedValueOnce(first)
        .mockResolvedValueOnce(list('one', 'next'))
        .mockResolvedValueOnce(page('p2', 'a2'))
        .mockResolvedValueOnce(list('two', null))
        .mockResolvedValueOnce(first);
    const search = useBlueskySearch(t, locale, props);
    search.form.value.q = 'news';
    await search.runSearch();
    const actor = search.result.value!.actors[0];
    const card = search.cards.value.actor(actor);
    await card.followers.toggle();
    await search.runSearch(true);
    expect(search.cards.value.actor(actor)).toBe(card);
    await card.followers.loadMore();
    expect(queryAt(3)).toMatchObject({
        actor: 'a1',
        cursor: 'next',
        limit: '3',
    });
    expect(card.followers.items).toEqual([{ did: 'one' }, { did: 'two' }]);
    expect(card.follows.open).toBe(false);
    await search.runSearch();
    expect(search.cards.value.actor(actor).followers.items).toEqual([]);
    expect(search.cards.value.actor(actor).followers.open).toBe(false);
});
