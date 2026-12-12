import {
    cardsByKey,
    createPagedList,
    createThread,
} from '@/composables/searchCards';
import { apiRequest } from '@/lib/api';
import { feed, followers, follows } from '@/routes/bluesky/actors';
import { likes, reposts, thread } from '@/routes/bluesky/posts';
import type {
    BlueskyActor,
    BlueskyActorListPayload,
    BlueskyPostListPayload,
    BlueskyPost,
    BlueskyThreadPayload,
    BlueskyInteractionPayload,
} from '../types';

type Page<T> = {
    items: T[];
    pagination: { hasMore: boolean; nextCursor: string | null };
};

export function createBlueskyCards(t: (key: string) => string, limit: number) {
    const failure = () => t('bluesky.errors.requestFailed');
    function list<T>(url: string, params: Record<string, string>) {
        return createPagedList(
            (cursor) =>
                apiRequest<Page<T>>(url, {
                    query: { ...params, limit, cursor },
                }),
            ({ items, pagination }) => ({
                items,
                nextCursor: pagination.hasMore ? pagination.nextCursor : null,
            }),
            failure
        );
    }

    return {
        actor: cardsByKey(
            (actor: BlueskyActor) => actor.did || actor.handle,
            (actor) => {
                const params = { actor: actor.did || actor.handle };

                return {
                    posts: list<BlueskyPostListPayload['items'][number]>(
                        feed.url(),
                        params
                    ),
                    followers: list<BlueskyActorListPayload['items'][number]>(
                        followers.url(),
                        params
                    ),
                    follows: list<BlueskyActorListPayload['items'][number]>(
                        follows.url(),
                        params
                    ),
                };
            }
        ),
        post: cardsByKey(
            (post: BlueskyPost) => post.id,
            ({ uri, cid }) => ({
                likes: list<BlueskyInteractionPayload['items'][number]>(
                    likes.url(),
                    { uri, cid }
                ),
                reposts: list<BlueskyInteractionPayload['items'][number]>(
                    reposts.url(),
                    { uri }
                ),
                thread: createThread(
                    () =>
                        apiRequest<BlueskyThreadPayload>(thread.url(), {
                            query: { uri },
                        }),
                    failure
                ),
            })
        ),
    };
}

export type BlueskyCards = ReturnType<typeof createBlueskyCards>;
