<script setup lang="ts">
import SearchResultsPanel from '@/components/ui/SearchResultsPanel.vue';
import { useI18n } from '@/composables/useI18n';
import type { MastodonCards } from '../composables/searchCards';
import type { MastodonSearchPayload } from '../types';
import MastodonAccountResultsSection from './MastodonAccountResultsSection.vue';
import MastodonHashtagResultsSection from './MastodonHashtagResultsSection.vue';
import MastodonStatusResultsSection from './MastodonStatusResultsSection.vue';

defineProps<{
    result: MastodonSearchPayload | null;
    loading: boolean;
    totalShown: number;
    formatDate: (value: string) => string;
    cards: MastodonCards;
}>();

const { t } = useI18n();
</script>

<template>
    <SearchResultsPanel
        :title="t('mastodon.search.resultTitle')"
        :shown-label="t('mastodon.search.shown')"
        :total-shown="totalShown"
        :loading="loading"
        :has-result="result !== null"
        :has-matches="
            result
                ? result.statuses.length > 0 ||
                  result.accounts.length > 0 ||
                  result.hashtags.length > 0
                : false
        "
        :loading-text="t('mastodon.search.searching')"
        :empty-text="t('mastodon.search.empty')"
        :no-matches-text="t('mastodon.search.noMatches')"
    >
        <MastodonStatusResultsSection
            :statuses="result?.statuses ?? []"
            :format-date="formatDate"
            :details="cards.context"
        />

        <MastodonAccountResultsSection
            :accounts="result?.accounts ?? []"
            :format-date="formatDate"
            :details="cards.account"
        />

        <MastodonHashtagResultsSection
            :hashtags="result?.hashtags ?? []"
            :format-date="formatDate"
            :details="cards.hashtag"
        />
    </SearchResultsPanel>
</template>
