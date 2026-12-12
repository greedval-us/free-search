<script setup lang="ts">
import { useI18n } from '@/composables/useI18n';
import { useLocaleFormatters } from '@/composables/useLocaleFormatters';
import type { CommentState } from '../../types';

defineProps<{ state: CommentState; repliesCount?: number | null }>();
const emit = defineEmits<{ loadMore: []; retry: [] }>();
const { t, locale } = useI18n();
const { formatUnixDate: formatDate } = useLocaleFormatters(locale);
</script>

<template>
    <div class="intel-subsection mt-3">
        <div class="mb-2 flex items-center justify-between">
            <p class="text-[11px] text-muted-foreground">
                {{ t('telegram.comments.title') }}:
                {{ state.items.length }}
                /
                {{ state.total || (repliesCount ?? 0) }}
            </p>
        </div>

        <p
            v-if="state.loading && state.items.length === 0"
            class="text-xs text-muted-foreground"
        >
            {{ t('telegram.comments.loading') }}
        </p>

        <p
            v-else-if="state.error && state.items.length === 0"
            class="text-xs break-words text-destructive"
        >
            {{ state.error }}
        </p>

        <p
            v-else-if="state.items.length === 0"
            class="text-xs text-muted-foreground"
        >
            {{ t('telegram.comments.notFound') }}
        </p>

        <div v-else class="space-y-2">
            <article
                v-for="comment in state.items"
                :key="comment.id"
                class="intel-list-card"
            >
                <div
                    class="mb-1 flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground"
                >
                    <span
                        >{{ t('telegram.comments.author') }}:
                        {{ comment.authorId ?? '-' }}</span
                    >
                    <span
                        >{{ t('telegram.comments.date') }}:
                        {{ formatDate(comment.date) }}</span
                    >
                </div>
                <p class="text-xs leading-relaxed text-foreground">
                    {{ comment.message || t('telegram.messages.noText') }}
                </p>
            </article>
        </div>

        <div v-if="!state.loading && state.hasMore" class="mt-2">
            <button
                type="button"
                :disabled="state.loading"
                class="intel-expand-button px-3 py-1"
                @click="emit('loadMore')"
            >
                {{ t('telegram.comments.loadMore') }}
            </button>
        </div>

        <p
            v-if="state.loading && state.items.length > 0"
            class="mt-2 text-xs text-muted-foreground"
        >
            {{ t('telegram.comments.loadingMore') }}
        </p>

        <p
            v-if="state.error && state.items.length > 0"
            class="mt-2 text-xs break-words text-destructive"
        >
            {{ state.error }}
        </p>
        <button
            v-if="state.error && !state.loading && !state.items.length"
            type="button"
            class="intel-expand-button mt-2 px-3 py-1"
            @click="emit('retry')"
        >
            {{ t('telegram.comments.toggleShow') }}
        </button>
    </div>
</template>
