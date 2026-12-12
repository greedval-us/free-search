<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ChevronDown, ChevronUp } from 'lucide-vue-next';
import { computed, onMounted } from 'vue';
import IntelAdvancedFilters from '@/components/ui/IntelAdvancedFilters.vue';
import SearchTabLayout from '@/components/ui/search/SearchTabLayout.vue';
import { useI18n } from '@/composables/useI18n';
import { useLocaleFormatters } from '@/composables/useLocaleFormatters';
import {
    getRepeatQueryParams,
    isRepeatAutorunEnabled,
    readRepeatQueryInt,
    readRepeatQueryParam,
} from '@/composables/useRepeatQuery';
import { useTelegramSearch } from '../composables/useTelegramSearch';
import type { TelegramPageProps } from '../types';

const { t, locale } = useI18n();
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
    isMediaOpen,
    toggleMedia,
    searchMessages,
    getCommentState,
    isSenderPopoverOpen,
    toggleSenderPopover,
    loadComments,
    toggleComments,
    commentsToggleLabel,
} = useTelegramSearch(t, searchLimits);

const canSearch = computed(() => form.chatUsername.trim().length > 0);
const loadedCount = computed(() => items.value.length);

const { formatUnixDate: formatDate } = useLocaleFormatters(locale);

const mediaLabel = (type: string) => {
    const map: Record<string, string> = {
        photo: t('telegram.mediaTypes.photo'),
        video: t('telegram.mediaTypes.video'),
        document: t('telegram.mediaTypes.document'),
        audio: t('telegram.mediaTypes.audio'),
        geo: t('telegram.mediaTypes.geo'),
        poll: t('telegram.mediaTypes.poll'),
        contact: t('telegram.mediaTypes.contact'),
        link_preview: t('telegram.mediaTypes.link_preview'),
        other: t('telegram.mediaTypes.other'),
        none: t('telegram.mediaTypes.none'),
    };

    return map[type] ?? t('telegram.mediaTypes.other');
};

onMounted(() => {
    const params = getRepeatQueryParams();

    if (!params) {
        return;
    }

    const tab = readRepeatQueryParam(params, ['tab']);

    if (tab !== '' && tab !== 'search') {
        return;
    }

    const chatUsername = readRepeatQueryParam(params, ['chatUsername']);
    const keyword = readRepeatQueryParam(params, ['q']);
    const fromUsername = readRepeatQueryParam(params, ['fromUsername']);
    const dateFrom = readRepeatQueryParam(params, ['dateFrom']);
    const dateTo = readRepeatQueryParam(params, ['dateTo']);
    const limit = readRepeatQueryInt(params, 'limit');

    if (chatUsername !== '') {
        form.chatUsername = chatUsername;
    }

    if (keyword !== '') {
        form.q = keyword;
    }

    if (fromUsername !== '') {
        form.fromUsername = fromUsername;
    }

    if (dateFrom !== '') {
        form.dateFrom = dateFrom;
    }

    if (dateTo !== '') {
        form.dateTo = dateTo;
    }

    if (limit !== null) {
        form.limit = limit;
        clampLimit();
    }

    if (isRepeatAutorunEnabled(params) && canSearch.value) {
        void searchMessages(false);
    }
});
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
        @submit="searchMessages(false)"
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
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-semibold">
                    {{ t('telegram.messages.title') }}
                </h2>
                <p class="text-xs text-muted-foreground">
                    {{ t('telegram.messages.shown') }}: {{ loadedCount }}
                    <template v-if="total !== null"> / {{ total }}</template>
                </p>
            </div>

            <div
                ref="messagesContainerRef"
                class="intel-scroll min-h-0 flex-1 overflow-y-auto overscroll-contain pr-1"
            >
                <div v-if="!loading && items.length === 0" class="intel-empty">
                    {{ t('telegram.messages.empty') }}
                </div>

                <div v-else class="space-y-3">
                    <article
                        v-for="item in items"
                        :key="item.id"
                        :data-post-id="item.id"
                        class="intel-result-card relative"
                    >
                        <div
                            class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                        >
                            <span
                                >{{ t('telegram.messages.authorId') }}:
                                {{ item.authorId ?? '-' }}</span
                            >
                            <span
                                >{{ t('telegram.messages.date') }}:
                                {{ formatDate(item.date) }}</span
                            >
                            <span
                                >{{ t('telegram.messages.views') }}:
                                {{ item.views ?? '-' }}</span
                            >
                            <span
                                >{{ t('telegram.messages.forwards') }}:
                                {{ item.forwards ?? '-' }}</span
                            >
                            <span
                                >{{ t('telegram.messages.replies') }}:
                                {{ item.repliesCount ?? '-' }}</span
                            >
                            <span
                                >{{ t('telegram.messages.media') }}:
                                {{ mediaLabel(item.media.type) }}</span
                            >
                            <span
                                v-if="item.gifts.hasGift"
                                class="text-amber-500"
                                >{{ t('telegram.messages.giftYes') }}</span
                            >
                        </div>

                        <p class="text-sm leading-relaxed text-foreground">
                            {{ item.message || t('telegram.messages.noText') }}
                        </p>

                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <a
                                v-if="item.telegramUrl"
                                :href="item.telegramUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="intel-link-pill"
                            >
                                {{ t('telegram.messages.openInTelegram') }}
                            </a>

                            <span
                                v-if="item.media.hasMedia"
                                class="rounded-full border border-input px-2 py-1 text-xs text-muted-foreground"
                            >
                                {{
                                    item.media.label ||
                                    mediaLabel(item.media.type)
                                }}
                            </span>

                            <button
                                v-if="item.media.hasMedia"
                                type="button"
                                class="intel-action"
                                @click="toggleMedia(item.id)"
                            >
                                {{
                                    isMediaOpen(item.id)
                                        ? t('telegram.messages.hideMedia')
                                        : t('telegram.messages.showMedia')
                                }}
                            </button>

                            <div
                                v-for="reaction in item.reactions"
                                :key="`${item.id}-${reaction.key}`"
                                class="inline-flex items-center gap-1"
                            >
                                <span
                                    class="rounded-full border border-input px-2 py-1 text-xs"
                                >
                                    {{ reaction.emoji }} {{ reaction.count }}
                                </span>

                                <button
                                    v-if="reaction.senderIds.length > 0"
                                    type="button"
                                    class="inline-flex h-6 w-6 shrink-0 cursor-pointer items-center justify-center rounded-full border border-input bg-card/80 text-[11px] text-foreground hover:bg-accent"
                                    @click="
                                        toggleSenderPopover(
                                            item.id,
                                            'reaction',
                                            reaction.key
                                        )
                                    "
                                >
                                    <ChevronUp
                                        v-if="
                                            isSenderPopoverOpen(
                                                item.id,
                                                'reaction',
                                                reaction.key
                                            )
                                        "
                                        class="h-3.5 w-3.5"
                                    />
                                    <ChevronDown v-else class="h-3.5 w-3.5" />
                                </button>
                            </div>

                            <div
                                v-for="gift in item.gifts.entries"
                                :key="`${item.id}-${gift.key}`"
                                class="inline-flex items-center gap-1"
                            >
                                <span class="intel-warning-badge">
                                    {{ gift.label }}
                                </span>

                                <button
                                    v-if="gift.senderIds.length > 0"
                                    type="button"
                                    class="inline-flex h-6 w-6 shrink-0 cursor-pointer items-center justify-center rounded-full border border-amber-400/40 bg-amber-400/10 text-[11px] text-amber-700 hover:bg-amber-400/20 dark:text-amber-300"
                                    @click="
                                        toggleSenderPopover(
                                            item.id,
                                            'gift',
                                            gift.key
                                        )
                                    "
                                >
                                    <ChevronUp
                                        v-if="
                                            isSenderPopoverOpen(
                                                item.id,
                                                'gift',
                                                gift.key
                                            )
                                        "
                                        class="h-3.5 w-3.5"
                                    />
                                    <ChevronDown v-else class="h-3.5 w-3.5" />
                                </button>
                            </div>

                            <button
                                v-if="(item.repliesCount ?? 0) > 0"
                                type="button"
                                class="intel-action"
                                @click="toggleComments(item.id)"
                            >
                                {{
                                    commentsToggleLabel(
                                        item.id,
                                        item.repliesCount
                                    )
                                }}
                            </button>
                        </div>

                        <div class="mt-2 space-y-2">
                            <template
                                v-for="reaction in item.reactions"
                                :key="`${item.id}-${reaction.key}-popover`"
                            >
                                <div
                                    v-if="
                                        isSenderPopoverOpen(
                                            item.id,
                                            'reaction',
                                            reaction.key
                                        )
                                    "
                                    class="rounded-lg border border-border bg-card/95 p-3 shadow-xl"
                                >
                                    <p class="mb-2 text-xs font-semibold">
                                        {{ t('telegram.popover.reactionIds') }}
                                        {{ reaction.emoji }}
                                    </p>

                                    <div
                                        class="intel-scroll max-h-52 space-y-1 overflow-y-auto pr-1"
                                    >
                                        <p
                                            v-for="senderId in reaction.senderIds"
                                            :key="`${item.id}-${reaction.key}-sender-${senderId}`"
                                            class="intel-list-card"
                                        >
                                            {{ t('telegram.popover.id') }}:
                                            {{ senderId }}
                                        </p>
                                    </div>
                                </div>
                            </template>

                            <template
                                v-for="gift in item.gifts.entries"
                                :key="`${item.id}-${gift.key}-popover`"
                            >
                                <div
                                    v-if="
                                        isSenderPopoverOpen(
                                            item.id,
                                            'gift',
                                            gift.key
                                        )
                                    "
                                    class="rounded-lg border border-amber-400/40 bg-card/95 p-3 shadow-xl"
                                >
                                    <p class="mb-2 text-xs font-semibold">
                                        {{ t('telegram.popover.giftIds') }}
                                        {{ gift.label }}
                                    </p>

                                    <div
                                        class="intel-scroll max-h-52 space-y-1 overflow-y-auto pr-1"
                                    >
                                        <p
                                            v-for="senderId in gift.senderIds"
                                            :key="`${item.id}-${gift.key}-sender-${senderId}`"
                                            class="intel-list-card"
                                        >
                                            {{ t('telegram.popover.id') }}:
                                            {{ senderId }}
                                        </p>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div
                            v-if="item.media.hasMedia && isMediaOpen(item.id)"
                            class="intel-subsection mt-3 overflow-hidden"
                        >
                            <img
                                v-if="item.media.type === 'photo'"
                                :src="getMediaUrl(item.id)"
                                :alt="`media-${item.id}`"
                                class="max-h-[32rem] w-full rounded-md object-contain"
                                loading="lazy"
                            />

                            <video
                                v-else-if="item.media.type === 'video'"
                                :src="getMediaUrl(item.id)"
                                controls
                                preload="metadata"
                                class="max-h-[32rem] w-full rounded-md bg-black"
                            />

                            <audio
                                v-else-if="item.media.type === 'audio'"
                                :src="getMediaUrl(item.id)"
                                controls
                                preload="metadata"
                                class="w-full"
                            />

                            <div
                                v-else
                                class="flex flex-wrap items-center gap-2"
                            >
                                <span class="text-xs text-muted-foreground">
                                    {{
                                        t('telegram.messages.unsupportedMedia')
                                    }}
                                </span>
                                <a
                                    :href="getMediaUrl(item.id)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="intel-button-secondary h-auto rounded-lg px-3 py-1 text-xs"
                                >
                                    {{ t('telegram.messages.openFile') }}
                                </a>
                            </div>
                        </div>

                        <div
                            v-if="getCommentState(item.id).open"
                            class="intel-subsection mt-3"
                        >
                            <div class="mb-2 flex items-center justify-between">
                                <p class="text-[11px] text-muted-foreground">
                                    {{ t('telegram.comments.title') }}:
                                    {{ getCommentState(item.id).items.length }}
                                    /
                                    {{
                                        getCommentState(item.id).total ||
                                        (item.repliesCount ?? 0)
                                    }}
                                </p>
                            </div>

                            <p
                                v-if="
                                    getCommentState(item.id).loading &&
                                    getCommentState(item.id).items.length === 0
                                "
                                class="text-xs text-muted-foreground"
                            >
                                {{ t('telegram.comments.loading') }}
                            </p>

                            <p
                                v-else-if="
                                    getCommentState(item.id).error &&
                                    getCommentState(item.id).items.length === 0
                                "
                                class="text-xs break-words text-destructive"
                            >
                                {{ getCommentState(item.id).error }}
                            </p>

                            <p
                                v-else-if="
                                    getCommentState(item.id).items.length === 0
                                "
                                class="text-xs text-muted-foreground"
                            >
                                {{ t('telegram.comments.notFound') }}
                            </p>

                            <div v-else class="space-y-2">
                                <article
                                    v-for="comment in getCommentState(item.id)
                                        .items"
                                    :key="`${item.id}-comment-${comment.id}`"
                                    class="intel-list-card"
                                >
                                    <div
                                        class="mb-1 flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground"
                                    >
                                        <span
                                            >{{
                                                t('telegram.comments.author')
                                            }}:
                                            {{ comment.authorId ?? '-' }}</span
                                        >
                                        <span
                                            >{{ t('telegram.comments.date') }}:
                                            {{ formatDate(comment.date) }}</span
                                        >
                                    </div>
                                    <p
                                        class="text-xs leading-relaxed text-foreground"
                                    >
                                        {{
                                            comment.message ||
                                            t('telegram.messages.noText')
                                        }}
                                    </p>
                                </article>
                            </div>

                            <div
                                v-if="
                                    !getCommentState(item.id).loading &&
                                    getCommentState(item.id).hasMore
                                "
                                class="mt-2"
                            >
                                <button
                                    type="button"
                                    :disabled="getCommentState(item.id).loading"
                                    class="intel-expand-button px-3 py-1"
                                    @click="loadComments(item.id, true)"
                                >
                                    {{ t('telegram.comments.loadMore') }}
                                </button>
                            </div>

                            <p
                                v-if="
                                    getCommentState(item.id).loading &&
                                    getCommentState(item.id).items.length > 0
                                "
                                class="mt-2 text-xs text-muted-foreground"
                            >
                                {{ t('telegram.comments.loadingMore') }}
                            </p>

                            <p
                                v-if="
                                    getCommentState(item.id).error &&
                                    getCommentState(item.id).items.length > 0
                                "
                                class="mt-2 text-xs break-words text-destructive"
                            >
                                {{ getCommentState(item.id).error }}
                            </p>
                        </div>
                    </article>
                </div>
            </div>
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
