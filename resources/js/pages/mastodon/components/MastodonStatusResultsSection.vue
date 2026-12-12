<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from '@/composables/useI18n';
import type { MastodonCards } from '../composables/searchCards';
import type { MastodonStatus } from '../types';
import MastodonReplyThread from './MastodonReplyThread.vue';
import MastodonStatusCard from './MastodonStatusCard.vue';

const props = defineProps<{
    statuses: MastodonStatus[];
    formatDate: (value: string) => string;
    details: MastodonCards['context'];
}>();

const { t } = useI18n();
const cards = computed(() =>
    props.statuses.map((status) => ({
        status,
        state: props.details(status.id),
    }))
);
</script>

<template>
    <section v-if="statuses.length > 0" class="space-y-3">
        <div class="intel-subsection-title">
            {{ t('mastodon.sections.statuses') }}
        </div>
        <MastodonStatusCard
            v-for="{ status, state } in cards"
            :key="status.id"
            :status="status"
            :format-date="formatDate"
            :show-language="true"
            :show-media-count="true"
        >
            <template #actions>
                <button
                    v-if="status.repliesCount > 0"
                    type="button"
                    class="intel-action"
                    @click="state.toggle()"
                >
                    {{
                        state.open
                            ? t('mastodon.comments.hide')
                            : `${t('mastodon.comments.show')} (${status.repliesCount})`
                    }}
                </button>
            </template>

            <template #details>
                <div v-if="state.open" class="intel-subsection">
                    <p
                        v-if="state.loading"
                        class="text-xs text-muted-foreground"
                    >
                        {{ t('mastodon.comments.loading') }}
                    </p>

                    <p
                        v-else-if="state.error"
                        class="text-xs break-words text-destructive"
                    >
                        {{ state.error }}
                    </p>

                    <div v-else-if="state.data" class="space-y-3">
                        <div
                            v-if="state.data.ancestors.length > 0"
                            class="space-y-2"
                        >
                            <div class="intel-subsection-title">
                                {{ t('mastodon.comments.ancestors') }}
                            </div>
                            <article
                                v-for="item in state.data.ancestors"
                                :key="`${status.id}-ancestor-${item.id}`"
                                class="rounded-md border border-border/70 bg-background/70 p-2"
                            >
                                <div
                                    class="mb-1 text-[11px] text-muted-foreground"
                                >
                                    @{{ item.account.acct }} |
                                    {{ formatDate(item.createdAt) }}
                                </div>
                                <p
                                    class="text-xs leading-relaxed text-foreground"
                                >
                                    {{
                                        item.content ||
                                        t('mastodon.search.noText')
                                    }}
                                </p>
                            </article>
                        </div>

                        <div class="space-y-2">
                            <div class="intel-subsection-title">
                                {{ t('mastodon.comments.replies') }}
                            </div>

                            <p
                                v-if="state.data.descendants.length === 0"
                                class="text-xs text-muted-foreground"
                            >
                                {{ t('mastodon.comments.empty') }}
                            </p>

                            <MastodonReplyThread
                                v-else
                                :items="state.data.descendantsTree"
                                :no-text-label="t('mastodon.search.noText')"
                            />
                        </div>
                    </div>
                </div>
            </template>
        </MastodonStatusCard>
    </section>
</template>
