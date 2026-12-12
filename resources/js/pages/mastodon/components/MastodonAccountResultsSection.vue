<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from '@/composables/useI18n';
import type { MastodonCards } from '../composables/searchCards';
import type { MastodonAccount } from '../types';
import MastodonAccountCard from './MastodonAccountCard.vue';
import MastodonStatusCard from './MastodonStatusCard.vue';

const props = defineProps<{
    accounts: MastodonAccount[];
    formatDate: (value: string) => string;
    details: MastodonCards['account'];
}>();

const { t } = useI18n();
const cards = computed(() =>
    props.accounts.map((account) => ({
        account,
        state: props.details(account.id),
    }))
);
</script>

<template>
    <section v-if="accounts.length > 0" class="space-y-3">
        <div class="intel-subsection-title">
            {{ t('mastodon.sections.accounts') }}
        </div>

        <MastodonAccountCard
            v-for="{ account, state } in cards"
            :key="account.id"
            :account="account"
            :format-date="formatDate"
        >
            <template #actions>
                <button
                    type="button"
                    class="intel-action"
                    @click="state.statuses.toggle()"
                >
                    {{
                        state.statuses.open
                            ? t('mastodon.accounts.hidePosts')
                            : t('mastodon.accounts.showPosts')
                    }}
                </button>

                <button
                    type="button"
                    class="intel-action"
                    @click="state.followers.toggle()"
                >
                    {{
                        state.followers.open
                            ? t('mastodon.accounts.hideFollowers')
                            : t('mastodon.accounts.showFollowers')
                    }}
                </button>
            </template>

            <template #details>
                <div v-if="state.statuses.open" class="intel-subsection">
                    <p
                        v-if="state.statuses.loading"
                        class="text-xs text-muted-foreground"
                    >
                        {{ t('mastodon.comments.loading') }}
                    </p>

                    <p
                        v-else-if="state.statuses.error"
                        class="text-xs break-words text-destructive"
                    >
                        {{ state.statuses.error }}
                    </p>

                    <div v-else class="space-y-2">
                        <div class="intel-subsection-title">
                            {{ t('mastodon.accounts.postsSection') }}
                        </div>

                        <p
                            v-if="state.statuses.items.length === 0"
                            class="text-xs text-muted-foreground"
                        >
                            {{ t('mastodon.accounts.emptyPosts') }}
                        </p>

                        <MastodonStatusCard
                            v-for="status in state.statuses.items"
                            :key="`${account.id}-status-${status.id}`"
                            :status="status"
                            :format-date="formatDate"
                            compact
                        />

                        <div v-if="state.statuses.hasMore" class="pt-1">
                            <button
                                :disabled="state.statuses.loadingMore"
                                class="cursor-pointer rounded-md border border-input bg-background px-3 py-2 text-xs font-medium hover:bg-accent disabled:cursor-not-allowed disabled:opacity-60"
                                @click="state.statuses.loadMore()"
                            >
                                {{
                                    state.statuses.loadingMore
                                        ? t('mastodon.search.loadingMore')
                                        : t('mastodon.search.loadMore')
                                }}
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="state.followers.open" class="intel-subsection">
                    <p
                        v-if="state.followers.loading"
                        class="text-xs text-muted-foreground"
                    >
                        {{ t('mastodon.comments.loading') }}
                    </p>

                    <p
                        v-else-if="state.followers.error"
                        class="text-xs break-words text-destructive"
                    >
                        {{ state.followers.error }}
                    </p>

                    <div v-else class="space-y-2">
                        <div class="intel-subsection-title">
                            {{ t('mastodon.accounts.followersSection') }}
                        </div>

                        <p
                            v-if="state.followers.items.length === 0"
                            class="text-xs text-muted-foreground"
                        >
                            {{ t('mastodon.accounts.emptyFollowers') }}
                        </p>

                        <MastodonAccountCard
                            v-for="follower in state.followers.items"
                            :key="`${account.id}-follower-${follower.id}`"
                            :account="follower"
                            :format-date="formatDate"
                            compact
                        />

                        <div v-if="state.followers.hasMore" class="pt-1">
                            <button
                                :disabled="state.followers.loadingMore"
                                class="cursor-pointer rounded-md border border-input bg-background px-3 py-2 text-xs font-medium hover:bg-accent disabled:cursor-not-allowed disabled:opacity-60"
                                @click="state.followers.loadMore()"
                            >
                                {{
                                    state.followers.loadingMore
                                        ? t('mastodon.search.loadingMore')
                                        : t('mastodon.search.loadMore')
                                }}
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        </MastodonAccountCard>
    </section>
</template>
