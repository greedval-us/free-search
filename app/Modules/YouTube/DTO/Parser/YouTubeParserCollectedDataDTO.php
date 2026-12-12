<?php

namespace App\Modules\YouTube\DTO\Parser;

use App\Support\Contracts\ArrayPayloadable;

final class YouTubeParserCollectedDataDTO implements ArrayPayloadable
{
    /**
     * @param  array<string, bool>  $commentIds
     * @param  array<string, string>  $threadParentMap
     * @param  array<int, array<string, mixed>>  $commentsIndex
     * @param  array<string, array<string, mixed>>  $repliesById
     */
    public function __construct(
        private array $commentIds = [],
        private array $threadParentMap = [],
        private array $commentsIndex = [],
        private array $repliesById = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            commentIds: self::boolMap($payload['commentIds'] ?? []),
            threadParentMap: self::stringMap($payload['threadParentMap'] ?? []),
            commentsIndex: self::items($payload['commentsIndex'] ?? []),
            repliesById: array_column(self::items($payload['repliesIndex'] ?? []), null, 'replyId'),
        );
    }

    public function commentsCount(): int
    {
        return count($this->commentsIndex);
    }

    public function repliesCount(): int
    {
        return count($this->repliesById);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function commentsIndex(): array
    {
        return $this->commentsIndex;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function repliesIndex(): array
    {
        return array_values($this->repliesById);
    }

    public function threadParentId(string $threadId): string
    {
        return (string) ($this->threadParentMap[$threadId] ?? '');
    }

    /**
     * @param  array<string, mixed>  $presented
     */
    public function appendCommentThread(array $presented, string $videoId): bool
    {
        $commentId = (string) ($presented['id'] ?? '');
        $threadId = (string) ($presented['threadId'] ?? '');

        if ($commentId === '' || $threadId === '') {
            return false;
        }

        if (! isset($this->commentIds[$commentId])) {
            $this->commentIds[$commentId] = true;
            $this->commentsIndex[] = [
                'commentId' => $commentId,
                'threadId' => $threadId,
                'videoId' => $videoId,
                'author' => (string) ($presented['author'] ?? ''),
                'authorChannelUrl' => (string) ($presented['authorChannelUrl'] ?? ''),
                'text' => (string) ($presented['text'] ?? ''),
                'likeCount' => (int) ($presented['likeCount'] ?? 0),
                'publishedAt' => (string) ($presented['publishedAt'] ?? ''),
                'updatedAt' => (string) ($presented['updatedAt'] ?? ''),
                'replyCount' => (int) ($presented['replyCount'] ?? 0),
            ];
        }

        $this->threadParentMap[$threadId] = $commentId;

        return true;
    }

    /**
     * @param  array<string, mixed>  $reply
     */
    public function addReply(array $reply, string $parentCommentId, string $threadId): void
    {
        $replyId = (string) ($reply['id'] ?? '');
        if ($replyId === '') {
            return;
        }

        unset($reply['id']);
        if (isset($this->repliesById[$replyId])) {
            // A partial page must not erase fields already saved in the checkpoint.
            $fields = array_filter($reply, static fn (mixed $value): bool => $value !== '' && $value !== null);
            $this->repliesById[$replyId] = array_replace($this->repliesById[$replyId], $fields);

            return;
        }

        $this->repliesById[$replyId] = [
            'replyId' => $replyId,
            'parentCommentId' => $parentCommentId,
            'threadId' => $threadId,
            ...$reply,
        ] + ['likeCount' => 0];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'commentIds' => $this->commentIds,
            'replyIds' => array_fill_keys(array_keys($this->repliesById), true),
            'threadParentMap' => $this->threadParentMap,
            'commentsIndex' => $this->commentsIndex,
            'repliesIndex' => $this->repliesIndex(),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private static function boolMap(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $normalized = [];

        foreach ($value as $key => $flag) {
            $normalized[(string) $key] = (bool) $flag;
        }

        return $normalized;
    }

    /**
     * @return array<string, string>
     */
    private static function stringMap(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $normalized = [];

        foreach ($value as $key => $item) {
            $normalized[(string) $key] = (string) $item;
        }

        return $normalized;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function items(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, static fn (mixed $item): bool => is_array($item)));
    }
}
