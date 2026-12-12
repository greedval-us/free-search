<?php

namespace App\Modules\Bluesky\Parser;

use App\Modules\Bluesky\Enums\BlueskyParserInteractionKind;
use App\Support\Contracts\ArrayPayloadable;

final class BlueskyParserAccumulator implements ArrayPayloadable
{
    /** @param array<string, mixed>|null $profile */
    public function __construct(
        private ?array $profile = null,
        private readonly BlueskyParserIndex $posts = new BlueskyParserIndex,
        private readonly BlueskyParserIndex $authoredReplies = new BlueskyParserIndex,
        private readonly BlueskyParserIndex $receivedReplies = new BlueskyParserIndex,
        private readonly BlueskyParserIndex $followers = new BlueskyParserIndex,
        private readonly BlueskyParserIndex $follows = new BlueskyParserIndex,
        private readonly BlueskyParserIndex $reactions = new BlueskyParserIndex,
    ) {}

    /** @param array<string, mixed> $payload */
    public static function fromArray(array $payload): self
    {
        return new self(
            profile: is_array($payload['profile'] ?? null) ? $payload['profile'] : null,
            posts: BlueskyParserIndex::fromCheckpoint($payload, 'postIds', 'postsIndex'),
            authoredReplies: BlueskyParserIndex::fromCheckpoint($payload, 'authoredReplyIds', 'authoredRepliesIndex'),
            receivedReplies: BlueskyParserIndex::fromCheckpoint($payload, 'receivedReplyIds', 'receivedRepliesIndex'),
            followers: BlueskyParserIndex::fromCheckpoint($payload, 'followersIds', 'followersIndex'),
            follows: BlueskyParserIndex::fromCheckpoint($payload, 'followsIds', 'followsIndex'),
            reactions: BlueskyParserIndex::fromCheckpoint($payload, 'reactionIds', 'reactionsIndex'),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function profile(): ?array
    {
        return $this->profile;
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    public function setProfile(array $profile): void
    {
        $this->profile = $profile;
    }

    public function actorIdentifier(): string
    {
        return (string) ($this->profile['did'] ?? $this->profile['handle'] ?? '');
    }

    public function profileDid(): string
    {
        return (string) ($this->profile['did'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function recordFeedItem(array $item): void
    {
        $uri = (string) ($item['uri'] ?? $item['id'] ?? '');
        $index = ($item['postType'] ?? 'post') === 'reply' ? $this->authoredReplies : $this->posts;
        $index->append($uri, $item);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function recordFollower(array $item): void
    {
        $this->followers->append((string) ($item['did'] ?? ''), $item);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function recordFollow(array $item): void
    {
        $this->follows->append((string) ($item['did'] ?? ''), $item);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function recordReaction(
        string $postUri,
        string $postCid,
        BlueskyParserInteractionKind $kind,
        array $item,
    ): void {
        $actor = is_array($item['actor'] ?? null) ? $item['actor'] : [];
        $did = (string) ($actor['did'] ?? '');
        if ($did === '') {
            return;
        }

        $reactionId = implode(':', [$postUri, $kind->value, $did, (string) ($item['createdAt'] ?? '')]);
        $this->reactions->append($reactionId, [
            'postUri' => $postUri,
            'postCid' => $postCid,
            'kind' => rtrim($kind->value, 's'),
            'actor' => $actor,
            'createdAt' => (string) ($item['createdAt'] ?? ''),
            'indexedAt' => (string) ($item['indexedAt'] ?? ''),
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $replies
     */
    public function recordReceivedReplies(string $rootPostUri, array $replies): void
    {
        foreach ($replies as $reply) {
            $replyUri = (string) ($reply['uri'] ?? '');

            $this->receivedReplies->append($replyUri, ['rootPostUri' => $rootPostUri, ...$reply]);
        }
    }

    public function authoredCount(): int
    {
        return count($this->posts->items()) + count($this->authoredReplies->items());
    }

    /** @return array<string, mixed> */
    public function authoredItem(int $index): array
    {
        return $this->posts->items()[$index] ?? $this->authoredReplies->items()[$index - count($this->posts->items())] ?? [];
    }

    /** @return array<string, int> */
    public function stats(): array
    {
        return [
            'processedPosts' => count($this->posts->items()),
            'processedAuthoredReplies' => count($this->authoredReplies->items()),
            'processedReceivedReplies' => count($this->receivedReplies->items()),
            'processedFollowers' => count($this->followers->items()),
            'processedFollows' => count($this->follows->items()),
            'processedReactions' => count($this->reactions->items()),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function postsIndex(): array
    {
        return $this->posts->items();
    }

    /** @return list<array<string, mixed>> */
    public function authoredRepliesIndex(): array
    {
        return $this->authoredReplies->items();
    }

    /** @return list<array<string, mixed>> */
    public function receivedRepliesIndex(): array
    {
        return $this->receivedReplies->items();
    }

    /** @return list<array<string, mixed>> */
    public function followersIndex(): array
    {
        return $this->followers->items();
    }

    /** @return list<array<string, mixed>> */
    public function followsIndex(): array
    {
        return $this->follows->items();
    }

    /** @return list<array<string, mixed>> */
    public function reactionsIndex(): array
    {
        return $this->reactions->items();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'profile' => $this->profile,
            'postIds' => $this->posts->ids(),
            'authoredReplyIds' => $this->authoredReplies->ids(),
            'receivedReplyIds' => $this->receivedReplies->ids(),
            'followersIds' => $this->followers->ids(),
            'followsIds' => $this->follows->ids(),
            'reactionIds' => $this->reactions->ids(),
            'postsIndex' => $this->posts->items(),
            'authoredRepliesIndex' => $this->authoredReplies->items(),
            'receivedRepliesIndex' => $this->receivedReplies->items(),
            'followersIndex' => $this->followers->items(),
            'followsIndex' => $this->follows->items(),
            'reactionsIndex' => $this->reactions->items(),
        ];
    }
}
