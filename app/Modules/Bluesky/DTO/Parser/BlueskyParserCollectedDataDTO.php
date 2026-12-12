<?php

namespace App\Modules\Bluesky\DTO\Parser;

use App\Modules\Bluesky\Enums\BlueskyParserInteractionKind;
use App\Support\Contracts\ArrayPayloadable;

final class BlueskyParserCollectedDataDTO implements ArrayPayloadable
{
    private readonly BlueskyParserIndex $posts;

    private readonly BlueskyParserIndex $authoredReplies;

    private readonly BlueskyParserIndex $receivedReplies;

    private readonly BlueskyParserIndex $followers;

    private readonly BlueskyParserIndex $follows;

    private readonly BlueskyParserIndex $reactions;

    /**
     * @param  array<string, mixed>|null  $profile
     * @param  array<string, bool>  $postIds
     * @param  array<string, bool>  $authoredReplyIds
     * @param  array<string, bool>  $receivedReplyIds
     * @param  array<string, bool>  $followersIds
     * @param  array<string, bool>  $followsIds
     * @param  array<string, bool>  $reactionIds
     * @param  array<int, array<string, mixed>>  $postsIndex
     * @param  array<int, array<string, mixed>>  $authoredRepliesIndex
     * @param  array<int, array<string, mixed>>  $receivedRepliesIndex
     * @param  array<int, array<string, mixed>>  $followersIndex
     * @param  array<int, array<string, mixed>>  $followsIndex
     * @param  array<int, array<string, mixed>>  $reactionsIndex
     */
    public function __construct(
        private ?array $profile = null,
        array $postIds = [],
        array $authoredReplyIds = [],
        array $receivedReplyIds = [],
        array $followersIds = [],
        array $followsIds = [],
        array $reactionIds = [],
        array $postsIndex = [],
        array $authoredRepliesIndex = [],
        array $receivedRepliesIndex = [],
        array $followersIndex = [],
        array $followsIndex = [],
        array $reactionsIndex = [],
    ) {
        $this->posts = new BlueskyParserIndex($postIds, $postsIndex);
        $this->authoredReplies = new BlueskyParserIndex($authoredReplyIds, $authoredRepliesIndex);
        $this->receivedReplies = new BlueskyParserIndex($receivedReplyIds, $receivedRepliesIndex);
        $this->followers = new BlueskyParserIndex($followersIds, $followersIndex);
        $this->follows = new BlueskyParserIndex($followsIds, $followsIndex);
        $this->reactions = new BlueskyParserIndex($reactionIds, $reactionsIndex);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            profile: is_array($payload['profile'] ?? null) ? $payload['profile'] : null,
            postIds: is_array($payload['postIds'] ?? null) ? $payload['postIds'] : [],
            authoredReplyIds: is_array($payload['authoredReplyIds'] ?? null) ? $payload['authoredReplyIds'] : [],
            receivedReplyIds: is_array($payload['receivedReplyIds'] ?? null) ? $payload['receivedReplyIds'] : [],
            followersIds: is_array($payload['followersIds'] ?? null) ? $payload['followersIds'] : [],
            followsIds: is_array($payload['followsIds'] ?? null) ? $payload['followsIds'] : [],
            reactionIds: is_array($payload['reactionIds'] ?? null) ? $payload['reactionIds'] : [],
            postsIndex: is_array($payload['postsIndex'] ?? null) ? $payload['postsIndex'] : [],
            authoredRepliesIndex: is_array($payload['authoredRepliesIndex'] ?? null) ? $payload['authoredRepliesIndex'] : [],
            receivedRepliesIndex: is_array($payload['receivedRepliesIndex'] ?? null) ? $payload['receivedRepliesIndex'] : [],
            followersIndex: is_array($payload['followersIndex'] ?? null) ? $payload['followersIndex'] : [],
            followsIndex: is_array($payload['followsIndex'] ?? null) ? $payload['followsIndex'] : [],
            reactionsIndex: is_array($payload['reactionsIndex'] ?? null) ? $payload['reactionsIndex'] : [],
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
        return $this->postsCount() + $this->authoredRepliesCount();
    }

    /** @return array<string, mixed> */
    public function authoredItem(int $index): array
    {
        return $this->posts->items()[$index] ?? $this->authoredReplies->items()[$index - $this->postsCount()] ?? [];
    }

    public function postsCount(): int
    {
        return count($this->posts->items());
    }

    public function authoredRepliesCount(): int
    {
        return count($this->authoredReplies->items());
    }

    public function receivedRepliesCount(): int
    {
        return count($this->receivedReplies->items());
    }

    public function followersCount(): int
    {
        return count($this->followers->items());
    }

    public function followsCount(): int
    {
        return count($this->follows->items());
    }

    public function reactionsCount(): int
    {
        return count($this->reactions->items());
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
