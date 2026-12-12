<?php

namespace App\Modules\Bluesky\DTO\Request;

final readonly class BlueskySearchQueryDTO
{
    public function __construct(
        public string $query,
        public string $type,
        public int $limit,
        public string $cursor = '',
        public string $sort = 'latest',
        public string $language = '',
        public string $author = '',
        public string $mentions = '',
        public string $domain = '',
        public string $url = '',
        public string $tag = '',
        public string $since = '',
        public string $until = '',
        public ?string $postsCursor = null,
        public ?string $actorsCursor = null,
    ) {}

    public function includesPosts(): bool
    {
        return $this->type === 'posts'
            || ($this->type === 'all' && (! $this->hasSeparateCursors() || $this->postsCursor !== null));
    }

    public function includesActors(): bool
    {
        return $this->type === 'actors'
            || ($this->type === 'all' && (! $this->hasSeparateCursors() || $this->actorsCursor !== null));
    }

    private function hasSeparateCursors(): bool
    {
        // On subsequent combined pages only streams with a cursor are still active.
        return $this->postsCursor !== null || $this->actorsCursor !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toPostParams(): array
    {
        return array_filter([
            'q' => $this->query,
            'limit' => $this->limit,
            'cursor' => $this->postsCursor ?? $this->cursor,
            'sort' => $this->sort,
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * @return array<string, mixed>
     */
    public function toActorParams(): array
    {
        return array_filter([
            'q' => $this->query,
            'limit' => $this->limit,
            'cursor' => $this->actorsCursor ?? $this->cursor,
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
