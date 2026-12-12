<script setup lang="ts">
import SearchResultsPanel from '@/components/ui/SearchResultsPanel.vue';
import { useI18n } from '@/composables/useI18n';
import type { BlueskyCards } from '../composables/searchCards';
import type { BlueskySearchPayload } from '../types';
import BlueskyActorResultCard from './BlueskyActorResultCard.vue';
import BlueskyPostCard from './BlueskyPostCard.vue';

defineProps<{
    result: BlueskySearchPayload | null;
    loading: boolean;
    totalShown: number;
    formatDate: (value: string) => string;
    cards: BlueskyCards;
}>();

const { t } = useI18n();
</script>

<template>
    <SearchResultsPanel
        :title="t('bluesky.search.resultTitle')"
        :shown-label="t('bluesky.search.shown')"
        :total-shown="totalShown"
        :loading="loading"
        :has-result="result !== null"
        :has-matches="
            result ? result.posts.length > 0 || result.actors.length > 0 : false
        "
        :loading-text="t('bluesky.search.searching')"
        :empty-text="t('bluesky.search.empty')"
        :no-matches-text="t('bluesky.search.noMatches')"
    >
        <section v-if="result && result.posts.length > 0" class="space-y-3">
            <div class="flex items-center justify-between gap-3">
                <h3 class="intel-subsection-title">
                    {{ t('bluesky.sections.posts') }}
                </h3>
                <span class="text-xs text-muted-foreground">{{
                    result.posts.length
                }}</span>
            </div>

            <BlueskyPostCard
                v-for="post in result.posts"
                :key="post.id"
                :post="post"
                :format-date="formatDate"
                :details="cards.post(post)"
            />
        </section>

        <section v-if="result && result.actors.length > 0" class="space-y-3">
            <div class="flex items-center justify-between gap-3">
                <h3 class="intel-subsection-title">
                    {{ t('bluesky.sections.actors') }}
                </h3>
                <span class="text-xs text-muted-foreground">{{
                    result.actors.length
                }}</span>
            </div>

            <BlueskyActorResultCard
                v-for="actor in result.actors"
                :key="actor.did"
                :actor="actor"
                :state="cards.actor(actor)"
                :format-date="formatDate"
            />
        </section>
    </SearchResultsPanel>
</template>
