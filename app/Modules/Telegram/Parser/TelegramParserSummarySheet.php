<?php

namespace App\Modules\Telegram\Parser;

use App\Modules\Export\Excel\CollectionSummaryRows;
use App\Modules\Export\Excel\SheetDefinition;
use Carbon\Carbon;

/** One accumulator per workbook. Each detail row contributes its already calculated reaction count. */
final class TelegramParserSummarySheet
{
    private int $withMedia = 0;

    private int $withGifts = 0;

    private int $messageReactions = 0;

    private int $commentReactions = 0;

    public function addMessage(bool $hasMedia, bool $hasGift, int $reactionCount): void
    {
        $this->withMedia += (int) $hasMedia;
        $this->withGifts += (int) $hasGift;
        $this->messageReactions += $reactionCount;
    }

    public function addComment(int $reactionCount): void
    {
        $this->commentReactions += $reactionCount;
    }

    /** @param  array<string, mixed>  $payload */
    public function build(array $payload, string $timezone): SheetDefinition
    {
        $range = is_array($payload['range'] ?? null) ? $payload['range'] : [];
        $chatUsername = trim((string) ($payload['chatUsername'] ?? ''));
        $headings = __('exports.telegram.summary.headings');

        return new SheetDefinition(
            title: (string) __('exports.telegram.sheets.summary'),
            headings: is_array($headings) ? array_values($headings) : [],
            rows: [
                ...CollectionSummaryRows::fromPayload($payload),
                [(string) __('exports.telegram.summary.source'), 'Telegram'],
                [(string) __('exports.telegram.summary.channel'), $chatUsername],
                [(string) __('exports.telegram.summary.channel_url'), $this->buildChatUrl($chatUsername)],
                [(string) __('exports.telegram.summary.period'), (string) ($payload['period'] ?? '')],
                [(string) __('exports.telegram.summary.keyword'), (string) ($payload['keyword'] ?? '')],
                [(string) __('exports.telegram.summary.date_from'), (string) ($range['dateFrom'] ?? '')],
                [(string) __('exports.telegram.summary.date_to'), (string) ($range['dateTo'] ?? '')],
                [(string) __('exports.telegram.summary.is_channel'), (bool) ($payload['isChannel'] ?? false) ? __('exports.common.yes') : __('exports.common.no')],
                [(string) __('exports.telegram.summary.messages'), (int) ($payload['messagesCount'] ?? 0)],
                [(string) __('exports.telegram.summary.comments'), (int) ($payload['commentsCount'] ?? 0)],
                [(string) __('exports.telegram.summary.messages_with_media'), $this->withMedia],
                [(string) __('exports.telegram.summary.messages_with_gifts'), $this->withGifts],
                [(string) __('exports.telegram.summary.total_message_reactions'), $this->messageReactions],
                [(string) __('exports.telegram.summary.total_comment_reactions'), $this->commentReactions],
                [(string) __('exports.telegram.summary.generated_at'), Carbon::now($timezone)->toDateTimeString()],
            ],
            columnWidths: [
                'A' => 24,
                'B' => 42,
            ],
            hyperlinkColumns: ['B'],
        );
    }

    private function buildChatUrl(string $chatUsername): string
    {
        $chatUsername = ltrim(trim($chatUsername), '@');

        return $chatUsername !== '' ? sprintf('https://t.me/%s', $chatUsername) : '';
    }
}
