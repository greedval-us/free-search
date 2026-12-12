import { shallowReactive } from 'vue';
import { resolveApiErrorMessage } from '@/lib/api';
import type { ApiResult } from '@/lib/api';

// Each successful search owns a new set of cards. Appending a page keeps
// existing cards intact, and late responses only update their original card.
export function cardsByKey<T, Card>(
    key: (item: T) => string,
    create: (item: T) => Card
) {
    const cards = new Map<string, Card>();

    return (item: T) => {
        const id = key(item);
        const current = cards.get(id);

        if (current !== undefined) {
            return current;
        }

        const card = create(item);
        cards.set(id, card);

        return card;
    };
}

export function createThread<T>(
    fetch: () => Promise<ApiResult<T>>,
    failure: () => string
) {
    const state = shallowReactive({
        open: false,
        loading: false,
        error: null as string | null,
        data: null as T | null,
        async toggle() {
            state.open = !state.open;

            if (!state.open || state.loading || state.data) {
                return;
            }

            state.loading = true;
            state.error = null;

            try {
                const response = await fetch();

                if (response.ok) {
                    state.data = response.data;
                } else {
                    state.error = resolveApiErrorMessage(
                        response.message,
                        failure()
                    );
                }
            } finally {
                state.loading = false;
            }
        },
    });

    return state;
}

export function createPagedList<Payload, Item>(
    fetch: (cursor?: string) => Promise<ApiResult<Payload>>,
    page: (payload: Payload) => { items: Item[]; nextCursor: string | null },
    failure: () => string,
    key?: (item: Item) => string
) {
    let cursor: string | null = null;
    let loaded = false;
    const seen = new Set<string>();
    async function load() {
        if (state.loading || state.loadingMore || (loaded && !cursor)) {
            return;
        }

        state.loading = !loaded;
        state.loadingMore = loaded;
        state.error = null;

        try {
            const response = await fetch(cursor ?? undefined);

            if (!response.ok) {
                state.error = resolveApiErrorMessage(
                    response.message,
                    failure()
                );

                return;
            }

            const { items, nextCursor } = page(response.data);
            const fresh = key
                ? items.filter((item) => {
                      const id = key(item);

                      if (seen.has(id)) {
                          return false;
                      }

                      seen.add(id);

                      return true;
                  })
                : items;
            state.items = [...state.items, ...fresh];
            cursor = nextCursor;
            state.hasMore = !!cursor;
            loaded = true;
        } finally {
            state.loading = false;
            state.loadingMore = false;
        }
    }
    const state = shallowReactive({
        open: false,
        loading: false,
        loadingMore: false,
        error: null as string | null,
        items: [] as Item[],
        hasMore: false,
        async toggle() {
            state.open = !state.open;

            if (state.open && (!loaded || state.error)) {
                await load();
            }
        },
        loadMore: load,
    });

    return state;
}
