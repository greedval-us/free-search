<script setup lang="ts">
import { useI18n } from '@/composables/useI18n';
import type { BlueskyPost, BlueskyThreadNode } from '../types';

defineProps<{
    items: Array<BlueskyPost & { replies?: BlueskyThreadNode[] }>;
}>();
const { t } = useI18n();
</script>

<template>
    <div class="space-y-2">
        <div v-for="post in items" :key="post.id" class="intel-list-card">
            <div class="mb-1 flex flex-wrap items-center gap-2">
                <a
                    :href="post.author.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="font-medium text-primary hover:underline"
                >
                    {{ post.author.displayName || post.author.handle }}
                </a>
                <span class="text-muted-foreground"
                    >@{{ post.author.handle }}</span
                >
            </div>
            <p>{{ post.text || t('bluesky.search.noText') }}</p>
            <BlueskyThreadList
                v-if="post.replies?.length"
                :items="post.replies"
                class="mt-2 border-l border-border/70 pl-3"
            />
        </div>
    </div>
</template>
