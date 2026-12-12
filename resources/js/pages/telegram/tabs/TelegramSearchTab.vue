<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, shallowRef } from 'vue';
import IntelAdvancedFilters from '@/components/ui/IntelAdvancedFilters.vue';
import SearchTabLayout from '@/components/ui/search/SearchTabLayout.vue';
import { useI18n } from '@/composables/useI18n';
import { getRepeatQueryParams } from '@/composables/useRepeatQuery';
import { useTelegramSearch } from '../composables/useTelegramSearch';
import type { TelegramPageProps } from '../types';
import TelegramComments from './components/TelegramComments.vue';
import TelegramSearchMessage from './components/TelegramSearchMessage.vue';

const { t } = useI18n();
const activeSender = shallowRef<string | null>(null);
const { searchLimits } = usePage<TelegramPageProps>().props;

const {
    form,
    loading,
    loadingMore,
    error,
    items,
    total,
    hasMore,
    showAdvanced,
    searchPanelCollapsed,
    messagesContainerRef,
    clampLimit,
    getMediaUrl,
    searchMessages,
    restoreSearch,
    replayedPost,
    commentsByPost,
    loadComments,
    toggleComments,
} = useTelegramSearch(t, searchLimits);

const canSearch = computed(() => form.chatUsername.trim().length > 0);
const replay = computed(() => {
    const post = replayedPost.value;

    if (!post) {
        return null;
    }

    const username = post.chatUsername.replace(/^@+/, '');

    return {
        id: post.id,
        username,
        url: `https://t.me/${encodeURIComponent(username)}/${post.id}`,
        comments: commentsByPost.value[post.id],
    };
});

onMounted(() => {
    const params = getRepeatQueryParams();

    if (params) {
        void restoreSearch(params);
    }
});

const search = () => {
    activeSender.value = null;
    void searchMessages();
};
</script>

<template>
    <SearchTabLayout
        :title="t('telegram.search.title')"
        :help-label="t('telegram.help.label')"
        :help-text="t('telegram.search.help.overview')"
        :subtitle="t('telegram.search.filters')"
        :collapsed-text="t('telegram.search.collapsed')"
        :collapsed="searchPanelCollapsed"
        :show-advanced="showAdvanced"
        :loading="loading"
        :can-search="canSearch && !loadingMore"
        :advanced-show-aria="t('telegram.search.advancedAriaShow')"
        :advanced-hide-aria="t('telegram.search.advancedAriaHide')"
        :submit-label="t('telegram.search.find')"
        :searching-label="t('telegram.search.searching')"
        :error="error"
        @update:collapsed="searchPanelCollapsed = $event"
        @update:show-advanced="showAdvanced = $event"
        @submit="search"
    >
        <template #fields>
            <div
                class="grid min-w-0 flex-1 gap-3 md:grid-cols-2 xl:grid-cols-3"
            >
                <label class="intel-field">
                    <span class="intel-label">{{
                        t('telegram.search.channelUsername')
                    }}</span>
                    <input
                        v-model="form.chatUsername"
                        type="text"
                        class="intel-input"
                        :placeholder="t('telegram.search.placeholderChannel')"
                    />
                </label>

                <label class="intel-field">
                    <span class="intel-label">{{
                        t('telegram.search.keyword')
                    }}</span>
                    <input
                        v-model="form.q"
                        type="text"
                        class="intel-input"
                        :placeholder="t('telegram.search.placeholderKeyword')"
                    />
                </label>

                <label class="intel-field">
                    <span class="intel-label">{{
                        t('telegram.search.authorUsername')
                    }}</span>
                    <input
                        v-model="form.fromUsername"
                        type="text"
                        class="intel-input"
                        :placeholder="t('telegram.search.placeholderAuthor')"
                    />
                </label>
            </div>
        </template>
        <template #advanced>
            <IntelAdvancedFilters
                :open="!searchPanelCollapsed && showAdvanced"
                content-class="md:grid-cols-3"
            >
                <label class="intel-field">
                    <span class="intel-label">{{
                        t('telegram.search.limit')
                    }}</span>
                    <input
                        v-model.number="form.limit"
                        type="number"
                        min="1"
                        :max="searchLimits.max"
                        class="intel-input"
                        @input="clampLimit"
                        @blur="clampLimit"
                    />
                </label>

                <label class="intel-field">
                    <span class="intel-label">{{
                        t('telegram.search.dateFrom')
                    }}</span>
                    <input
                        v-model="form.dateFrom"
                        type="date"
                        class="intel-input"
                    />
                </label>

                <label class="intel-field">
                    <span class="intel-label">{{
                        t('telegram.search.dateTo')
                    }}</span>
                    <input
                        v-model="form.dateTo"
                        type="date"
                        class="intel-input"
                    />
                </label>
            </IntelAdvancedFilters>
        </template>
        <template #results>
            <article
                v-if="replay"
                :data-post-id="replay.id"
                class="intel-result-card intel-scroll min-h-0 overflow-y-auto"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold">
                        {{ t('telegram.comments.title') }} · @{{
                            replay.username
                        }}
                        · #{{ replay.id }}
                    </h2>
                    <a
                        :href="replay.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="intel-link-pill"
                    >
                        {{ t('telegram.messages.openInTelegram') }}
                    </a>
                </div>
                <TelegramComments
                    :state="replay.comments"
                    @load-more="loadComments(replay.id, true)"
                    @retry="loadComments(replay.id)"
                />
            </article>
            <template v-else>
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-semibold">
                        {{ t('telegram.messages.title') }}
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        {{ t('telegram.messages.shown') }}: {{ items.length }}
                        <template v-if="total !== null">
                            / {{ total }}</template
                        >
                    </p>
                </div>

                <div
                    ref="messagesContainerRef"
                    class="intel-scroll min-h-0 flex-1 overflow-y-auto overscroll-contain pr-1"
                >
                    <div
                        v-if="!loading && items.length === 0"
                        class="intel-empty"
                    >
                        {{ t('telegram.messages.empty') }}
                    </div>

                    <div v-else class="space-y-3">
                        <TelegramSearchMessage
                            v-for="item in items"
                            :key="item.id"
                            v-model:sender="activeSender"
                            :item="item"
                            :media-url="
                                item.media.hasMedia
                                    ? getMediaUrl(item.id)
                                    : undefined
                            "
                            :comments="commentsByPost[item.id]"
                            @toggle-comments="toggleComments(item.id)"
                            @load-more="loadComments(item.id, true)"
                            @retry="loadComments(item.id)"
                        />
                    </div>
                </div>
            </template>
        </template>
        <template #footer>
            <div v-if="hasMore" class="mt-4 flex justify-center">
                <button
                    :disabled="loadingMore"
                    class="intel-button-secondary h-auto px-4 py-2"
                    @click="searchMessages(true)"
                >
                    {{
                        loadingMore
                            ? t('telegram.messages.loadingMore')
                            : t('telegram.messages.loadMore')
                    }}
                </button>
            </div>
        </template>
    </SearchTabLayout>
</template>
