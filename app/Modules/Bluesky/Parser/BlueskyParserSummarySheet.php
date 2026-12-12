<?php

namespace App\Modules\Bluesky\Parser;

use App\Modules\Export\Excel\CollectionSummaryRows;
use App\Modules\Export\Excel\SheetDefinition;
use Carbon\Carbon;

/** Accumulates the current workbook's metrics as its detail rows are built. */
final class BlueskyParserSummarySheet
{
    private int $withMedia = 0;

    private int $withLinks = 0;

    private int $replies = 0;

    private int $reposts = 0;

    private int $likes = 0;

    private int $quotes = 0;

    private int $likeReactions = 0;

    private int $repostReactions = 0;

    /** @var array<string, true> */
    private array $languages = [];

    /** @var array<string, true> */
    private array $reactors = [];

    /** @param  array<string, mixed>  $item */
    public function addPost(array $item, bool $authored): void
    {
        $this->replies += (int) ($item['replyCount'] ?? 0);
        $this->reposts += (int) ($item['repostCount'] ?? 0);
        $this->likes += (int) ($item['likeCount'] ?? 0);
        $this->quotes += (int) ($item['quoteCount'] ?? 0);

        // Received replies contribute to engagement only.
        if (! $authored) {
            return;
        }
        $this->withMedia += (int) ! empty($item['hasMedia']);
        $this->withLinks += (int) ! empty($item['hasLinks']);
        $languages = is_array($item['languages'] ?? null) ? $item['languages'] : [];
        foreach ($languages as $language) {
            $value = trim((string) $language);
            if ($value !== '') {
                $this->languages[$value] = true;
            }
        }
    }

    public function addReaction(string $kind, string $did): void
    {
        $this->likeReactions += (int) ($kind === 'like');
        $this->repostReactions += (int) ($kind === 'repost');
        $did = trim($did);
        if ($did !== '') {
            $this->reactors[$did] = true;
        }
    }

    /** @param  array<string, mixed>  $payload */
    public function build(array $payload, string $timezone): SheetDefinition
    {
        $resolvedActor = is_array($payload['resolvedActor'] ?? null) ? $payload['resolvedActor'] : [];
        $headings = __('exports.bluesky.summary.headings');

        return new SheetDefinition(
            title: (string) __('exports.bluesky.sheets.summary'),
            headings: is_array($headings) ? array_values($headings) : [],
            rows: [
                ...CollectionSummaryRows::fromPayload($payload),
                [(string) __('exports.bluesky.summary.source'), 'Bluesky'],
                [(string) __('exports.bluesky.summary.actor_query'), (string) ($payload['actor'] ?? '')],
                [(string) __('exports.bluesky.summary.resolved_handle'), (string) ($resolvedActor['handle'] ?? '')],
                [(string) __('exports.bluesky.summary.resolved_did'), (string) ($resolvedActor['did'] ?? '')],
                [(string) __('exports.bluesky.summary.display_name'), (string) ($resolvedActor['displayName'] ?? '')],
                [(string) __('exports.bluesky.summary.profile_url'), (string) ($resolvedActor['url'] ?? '')],
                [(string) __('exports.bluesky.summary.profile_followers'), (int) ($resolvedActor['followersCount'] ?? 0)],
                [(string) __('exports.bluesky.summary.profile_follows'), (int) ($resolvedActor['followsCount'] ?? 0)],
                [(string) __('exports.bluesky.summary.profile_posts'), (int) ($resolvedActor['postsCount'] ?? 0)],
                [(string) __('exports.bluesky.summary.posts'), (int) ($payload['postsCount'] ?? 0)],
                [(string) __('exports.bluesky.summary.authored_replies'), (int) ($payload['authoredRepliesCount'] ?? 0)],
                [(string) __('exports.bluesky.summary.received_replies'), (int) ($payload['receivedRepliesCount'] ?? 0)],
                [(string) __('exports.bluesky.summary.followers'), (int) ($payload['followersCount'] ?? 0)],
                [(string) __('exports.bluesky.summary.follows'), (int) ($payload['followsCount'] ?? 0)],
                [(string) __('exports.bluesky.summary.reactions'), (int) ($payload['reactionsCount'] ?? 0)],
                [(string) __('exports.bluesky.summary.posts_with_media'), $this->withMedia],
                [(string) __('exports.bluesky.summary.posts_with_links'), $this->withLinks],
                [(string) __('exports.bluesky.summary.unique_languages'), count($this->languages)],
                [(string) __('exports.bluesky.summary.total_replies'), $this->replies],
                [(string) __('exports.bluesky.summary.total_reposts'), $this->reposts],
                [(string) __('exports.bluesky.summary.total_likes'), $this->likes],
                [(string) __('exports.bluesky.summary.total_quotes'), $this->quotes],
                [(string) __('exports.bluesky.summary.like_reactions'), $this->likeReactions],
                [(string) __('exports.bluesky.summary.repost_reactions'), $this->repostReactions],
                [(string) __('exports.bluesky.summary.unique_reactors'), count($this->reactors)],
                [(string) __('exports.bluesky.summary.generated_at'), Carbon::now($timezone)->toDateTimeString()],
            ],
            columnWidths: [
                'A' => 24,
                'B' => 42,
            ],
            hyperlinkColumns: ['B'],
        );
    }
}
