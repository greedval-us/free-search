import { computed } from 'vue';
import {
    cardsByKey,
    createPagedList,
    createThread,
} from '@/composables/searchCards';
import { apiRequest } from '@/lib/api';
import { followers, statuses } from '@/routes/mastodon/accounts';
import { context } from '@/routes/mastodon/statuses';
import { statuses as tagStatuses } from '@/routes/mastodon/tags';
import type {
    MastodonAccountStatusesPayload,
    MastodonAccountFollowersPayload,
    MastodonTagTimelinePayload,
    MastodonStatus,
    MastodonStatusContextPayload,
} from '../types';

function summarize(statuses: MastodonStatus[]) {
    const accounts = new Map<string, MastodonStatus['account']>();
    let postsWithMediaCount = 0;
    let postsWithLinksCount = 0;

    for (const post of statuses) {
        if (post.account.id) {
            accounts.set(post.account.id, post.account);
        }

        if (post.hasMedia) {
            postsWithMediaCount++;
        }

        if (post.hasLinks) {
            postsWithLinksCount++;
        }
    }

    const uniqueAccounts = Array.from(accounts.values());
    const instanceDomains = Array.from(
        new Set(
            uniqueAccounts
                .map((account) => account.instanceDomain)
                .filter(Boolean)
        )
    );

    return {
        uniqueAccounts,
        uniqueAccountsCount: uniqueAccounts.length,
        instanceDomains,
        uniqueInstancesCount: instanceDomains.length,
        postsWithMediaCount,
        postsWithLinksCount,
    };
}

export function createMastodonCards(t: (key: string) => string, limit: number) {
    const failure = () => t('mastodon.errors.requestFailed');
    const id = (value: string) => value;
    function list<
        Payload extends {
            pagination: { hasMore: boolean; nextMaxId: string | null };
        },
        Item extends { id: string },
    >(url: string, items: (payload: Payload) => Item[]) {
        return createPagedList(
            (maxId) => apiRequest<Payload>(url, { query: { limit, maxId } }),
            (payload) => ({
                items: items(payload),
                nextCursor: payload.pagination.hasMore
                    ? payload.pagination.nextMaxId
                    : null,
            }),
            failure,
            (item) => item.id
        );
    }

    return {
        account: cardsByKey(id, (accountId) => ({
            statuses: list(
                statuses.url(accountId),
                (data: MastodonAccountStatusesPayload) => data.statuses
            ),
            followers: list(
                followers.url(accountId),
                (data: MastodonAccountFollowersPayload) => data.accounts
            ),
        })),
        hashtag: cardsByKey(id, (name) => {
            const timeline = list(
                tagStatuses.url(encodeURIComponent(name)),
                (data: MastodonTagTimelinePayload) => data.statuses
            );
            const summary = computed(() => summarize(timeline.items));

            return {
                timeline,
                get summary() {
                    return summary.value;
                },
            };
        }),
        context: cardsByKey(id, (statusId) =>
            createThread(
                () =>
                    apiRequest<MastodonStatusContextPayload>(
                        context.url(statusId)
                    ),
                () => t('mastodon.errors.contextFailed')
            )
        ),
    };
}

export type MastodonCards = ReturnType<typeof createMastodonCards>;
