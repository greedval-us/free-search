<?php

declare(strict_types=1);

namespace App\Modules\YouTube\Parser;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

final readonly class YouTubeParserSummary
{
    private function __construct(
        public int $uniqueAuthors,
        public int $commentsWithReplies,
        public int $commentLikes,
        public int $replyLikes,
        public string $firstPublishedAt,
        public string $lastPublishedAt,
    ) {}

    public static function fromRows(array $comments, array $replies, string $timezone): self
    {
        $authors = [];
        $first = $last = null;
        $commentsWithReplies = 0;
        $likes = ['comments' => 0, 'replies' => 0];

        foreach (['comments' => $comments, 'replies' => $replies] as $sheet => $rows) {
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $url = trim((string) ($row['authorChannelUrl'] ?? ''));
                $name = trim((string) ($row['author'] ?? ''));
                if ($url !== '' || $name !== '') {
                    $authors[$url !== '' ? 'url:'.$url : 'name:'.$name] = true;
                }
                $likes[$sheet] += (int) ($row['likeCount'] ?? 0);
                if ($sheet === 'comments' && ($row['replyCount'] ?? 0) > 0) {
                    $commentsWithReplies++;
                }

                $value = trim((string) ($row['publishedAt'] ?? ''));
                if ($value === '') {
                    continue;
                }
                try {
                    $date = CarbonImmutable::parse($value, $timezone);
                } catch (InvalidFormatException) {
                    continue;
                }
                $first = $first === null || $date < $first ? $date : $first;
                $last = $last === null || $date >= $last ? $date : $last;
            }
        }

        return new self(
            count($authors),
            $commentsWithReplies,
            $likes['comments'],
            $likes['replies'],
            $first?->toDateTimeString() ?? '',
            $last?->toDateTimeString() ?? '',
        );
    }
}
