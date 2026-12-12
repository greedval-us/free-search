<script setup lang="ts">
import { useI18n } from '@/composables/useI18n';
import type { BlueskyCards } from '../composables/searchCards';
import type { BlueskyActor } from '../types';
import BlueskyActorProfileCard from './BlueskyActorProfileCard.vue';
import BlueskyCompactPostCard from './BlueskyCompactPostCard.vue';

defineProps<{
    actor: BlueskyActor;
    state: ReturnType<BlueskyCards['actor']>;
    formatDate: (value: string) => string;
}>();

const { t } = useI18n();
</script>

<template>
    <BlueskyActorProfileCard :actor="actor">
        <template #actions>
            <button
                type="button"
                class="intel-action"
                @click="state.posts.toggle()"
            >
                {{
                    state.posts.open
                        ? t('bluesky.accounts.hidePosts')
                        : t('bluesky.accounts.showPosts')
                }}
            </button>
            <button
                type="button"
                class="intel-action"
                @click="state.followers.toggle()"
            >
                {{
                    state.followers.open
                        ? t('bluesky.accounts.hideFollowers')
                        : t('bluesky.accounts.showFollowers')
                }}
            </button>
            <button
                type="button"
                class="intel-action"
                @click="state.follows.toggle()"
            >
                {{
                    state.follows.open
                        ? t('bluesky.accounts.hideFollows')
                        : t('bluesky.accounts.showFollows')
                }}
            </button>
        </template>

        <template #details>
            <div v-if="state.posts.open" class="intel-subsection">
                <p
                    v-if="state.posts.loading"
                    class="text-xs text-muted-foreground"
                >
                    {{ t('bluesky.engagement.loading') }}
                </p>
                <p
                    v-else-if="state.posts.error"
                    class="text-xs break-words text-destructive"
                >
                    {{ state.posts.error }}
                </p>
                <div v-else class="space-y-2">
                    <div class="intel-subsection-title">
                        {{ t('bluesky.accounts.postsSection') }}
                    </div>
                    <p
                        v-if="state.posts.items.length === 0"
                        class="text-xs text-muted-foreground"
                    >
                        {{ t('bluesky.accounts.emptyPosts') }}
                    </p>
                    <BlueskyCompactPostCard
                        v-for="post in state.posts.items"
                        :key="`${actor.did}-post-${post.id}`"
                        :post="post"
                        :format-date="formatDate"
                    />
                    <div v-if="state.posts.hasMore" class="pt-1">
                        <button
                            type="button"
                            :disabled="state.posts.loadingMore"
                            class="intel-expand-button"
                            @click="state.posts.loadMore()"
                        >
                            {{
                                state.posts.loadingMore
                                    ? t('bluesky.search.loadingMore')
                                    : t('bluesky.search.loadMore')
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
                    {{ t('bluesky.engagement.loading') }}
                </p>
                <p
                    v-else-if="state.followers.error"
                    class="text-xs break-words text-destructive"
                >
                    {{ state.followers.error }}
                </p>
                <div v-else class="space-y-2">
                    <div class="intel-subsection-title">
                        {{ t('bluesky.accounts.followersSection') }}
                    </div>
                    <p
                        v-if="state.followers.items.length === 0"
                        class="text-xs text-muted-foreground"
                    >
                        {{ t('bluesky.accounts.emptyFollowers') }}
                    </p>
                    <BlueskyActorProfileCard
                        v-for="follower in state.followers.items"
                        :key="`${actor.did}-follower-${follower.did}`"
                        :actor="follower"
                    />
                    <div v-if="state.followers.hasMore" class="pt-1">
                        <button
                            type="button"
                            :disabled="state.followers.loadingMore"
                            class="intel-expand-button"
                            @click="state.followers.loadMore()"
                        >
                            {{
                                state.followers.loadingMore
                                    ? t('bluesky.search.loadingMore')
                                    : t('bluesky.search.loadMore')
                            }}
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="state.follows.open" class="intel-subsection">
                <p
                    v-if="state.follows.loading"
                    class="text-xs text-muted-foreground"
                >
                    {{ t('bluesky.engagement.loading') }}
                </p>
                <p
                    v-else-if="state.follows.error"
                    class="text-xs break-words text-destructive"
                >
                    {{ state.follows.error }}
                </p>
                <div v-else class="space-y-2">
                    <div class="intel-subsection-title">
                        {{ t('bluesky.accounts.followsSection') }}
                    </div>
                    <p
                        v-if="state.follows.items.length === 0"
                        class="text-xs text-muted-foreground"
                    >
                        {{ t('bluesky.accounts.emptyFollows') }}
                    </p>
                    <BlueskyActorProfileCard
                        v-for="follow in state.follows.items"
                        :key="`${actor.did}-follow-${follow.did}`"
                        :actor="follow"
                    />
                    <div v-if="state.follows.hasMore" class="pt-1">
                        <button
                            type="button"
                            :disabled="state.follows.loadingMore"
                            class="intel-expand-button"
                            @click="state.follows.loadMore()"
                        >
                            {{
                                state.follows.loadingMore
                                    ? t('bluesky.search.loadingMore')
                                    : t('bluesky.search.loadMore')
                            }}
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </BlueskyActorProfileCard>
</template>
