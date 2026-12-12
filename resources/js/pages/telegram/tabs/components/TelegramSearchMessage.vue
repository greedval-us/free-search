<script setup lang="ts">
import { ChevronDown, ChevronUp } from 'lucide-vue-next';
import { shallowRef } from 'vue';
import { useI18n } from '@/composables/useI18n';
import { useLocaleFormatters } from '@/composables/useLocaleFormatters';
import type { CommentState, SearchItem } from '../../types';
import TelegramComments from './TelegramComments.vue';

const props = defineProps<{
    item: SearchItem;
    comments?: CommentState;
    mediaUrl?: string;
}>();
const emit = defineEmits<{ toggleComments: []; loadMore: []; retry: [] }>();
const { t, locale } = useI18n();
const mediaOpen = shallowRef(false);
const sender = defineModel<string | null>('sender', { required: true });
const senderKey = (kind: string, key: string) =>
    `${props.item.id}:${kind}:${key}`;
const toggleSender = (kind: string, key: string) => {
    const value = senderKey(kind, key);
    sender.value = sender.value === value ? null : value;
};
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
</script>
<template>
    <article :data-post-id="item.id" class="intel-result-card relative">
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
            <span v-if="item.gifts.hasGift" class="text-amber-500">{{
                t('telegram.messages.giftYes')
            }}</span>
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
                {{ item.media.label || mediaLabel(item.media.type) }}
            </span>

            <button
                v-if="item.media.hasMedia"
                type="button"
                class="intel-action"
                @click="mediaOpen = !mediaOpen"
            >
                {{
                    mediaOpen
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
                    @click="toggleSender('reaction', reaction.key)"
                >
                    <ChevronUp
                        v-if="sender === senderKey('reaction', reaction.key)"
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
                    @click="toggleSender('gift', gift.key)"
                >
                    <ChevronUp
                        v-if="sender === senderKey('gift', gift.key)"
                        class="h-3.5 w-3.5"
                    />
                    <ChevronDown v-else class="h-3.5 w-3.5" />
                </button>
            </div>

            <button
                v-if="(item.repliesCount ?? 0) > 0"
                type="button"
                class="intel-action"
                @click="emit('toggleComments')"
            >
                {{
                    comments?.open
                        ? t('telegram.comments.toggleHide')
                        : `${t('telegram.comments.toggleShow')} (${item.repliesCount})`
                }}
            </button>
        </div>

        <div class="mt-2 space-y-2">
            <template
                v-for="reaction in item.reactions"
                :key="`${item.id}-${reaction.key}-popover`"
            >
                <div
                    v-if="sender === senderKey('reaction', reaction.key)"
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
                    v-if="sender === senderKey('gift', gift.key)"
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
            v-if="item.media.hasMedia && mediaOpen"
            class="intel-subsection mt-3 overflow-hidden"
        >
            <img
                v-if="item.media.type === 'photo'"
                :src="mediaUrl"
                :alt="`media-${item.id}`"
                class="max-h-[32rem] w-full rounded-md object-contain"
                loading="lazy"
            />

            <video
                v-else-if="item.media.type === 'video'"
                :src="mediaUrl"
                controls
                preload="metadata"
                class="max-h-[32rem] w-full rounded-md bg-black"
            />

            <audio
                v-else-if="item.media.type === 'audio'"
                :src="mediaUrl"
                controls
                preload="metadata"
                class="w-full"
            />

            <div v-else class="flex flex-wrap items-center gap-2">
                <span class="text-xs text-muted-foreground">
                    {{ t('telegram.messages.unsupportedMedia') }}
                </span>
                <a
                    :href="mediaUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="intel-button-secondary h-auto rounded-lg px-3 py-1 text-xs"
                >
                    {{ t('telegram.messages.openFile') }}
                </a>
            </div>
        </div>

        <TelegramComments
            v-if="comments?.open"
            :state="comments"
            :replies-count="item.repliesCount"
            @load-more="emit('loadMore')"
            @retry="emit('retry')"
        />
    </article>
</template>
