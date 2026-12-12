<?php

namespace App\Modules\Bluesky\Analytics;

use App\Modules\Bluesky\DTO\Result\BlueskyAnalyticsResultDTO;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class BlueskyAnalyticsReportBuilder
{
    public const REACTION_METRICS = ['replyCount', 'repostCount', 'likeCount', 'quoteCount'];

    private const TOP_POSTS_LIMIT = 8;

    private const TOP_VALUES_LIMIT = 10;

    /**
     * @param  array<int, array<string, mixed>>  $posts
     * @param  array<string, mixed>|null  $profile
     */
    public function build(
        string $mode,
        string $target,
        ?array $profile,
        array $posts,
        int $pagesRequested,
        int $pagesLoaded,
        ?array $topMentions = null,
        string $timezone = 'UTC',
    ): BlueskyAnalyticsResultDTO {
        $postCollection = collect($posts);
        $metrics = array_flip(self::REACTION_METRICS);

        return new BlueskyAnalyticsResultDTO(
            profile: $profile,
            meta: [
                'mode' => $mode,
                'target' => $target,
                'resolvedTarget' => $this->buildResolvedTarget($mode, $profile, $target),
                'pagesRequested' => $pagesRequested,
                'pagesLoaded' => $pagesLoaded,
                'sampledPosts' => $postCollection->count(),
            ],
            summary: [
                'postsCount' => $postCollection->count(),
                'uniqueAuthorsCount' => $postCollection->pluck('author.did')->filter()->unique()->count(),
                'uniqueLanguagesCount' => $postCollection->pluck('languages')->flatten(1)->filter()->unique()->count(),
                'postsWithMediaCount' => $postCollection->where('hasMedia', true)->count(),
                'postsWithLinksCount' => $postCollection->where('hasLinks', true)->count(),
                'replyPostsCount' => $postCollection->where('postType', 'reply')->count(),
                'totalReplies' => $this->reactionTotal($postCollection, 'replyCount'),
                'totalReposts' => $this->reactionTotal($postCollection, 'repostCount'),
                'totalLikes' => $this->reactionTotal($postCollection, 'likeCount'),
                'totalQuotes' => $this->reactionTotal($postCollection, 'quoteCount'),
            ],
            timeline: $this->buildTimeline($postCollection, $timezone),
            topDomains: $this->countScalarValues($postCollection->pluck('domains')->flatten(1), 'domain'),
            topTags: $this->countScalarValues($postCollection->pluck('hashtags')->flatten(1), 'tag'),
            topAuthors: $this->buildTopAuthors($postCollection),
            topMentions: $topMentions ?? $this->buildTopMentions($postCollection),
            topLanguages: $this->countScalarValues($postCollection->pluck('languages')->flatten(1), 'language'),
            topPosts: $postCollection
                ->filter(static fn (array $post): bool => ! in_array(null, array_intersect_key($post, $metrics), true))
                ->sortByDesc(static fn (array $post): int => array_sum(array_intersect_key($post, $metrics)))
                ->take(self::TOP_POSTS_LIMIT)
                ->values()
                ->all(),
        );
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $posts
     * @return array<int, array<string, mixed>>
     */
    private function buildTimeline(Collection $posts, string $timezone): array
    {
        return $posts
            ->groupBy(function (array $post) use ($timezone): string {
                $timestamp = strtotime((string) ($post['createdAt'] ?? ''));

                return $timestamp === false ? 'unknown' : CarbonImmutable::createFromTimestampUTC($timestamp)->setTimezone($timezone)->toDateString();
            })
            ->map(function (Collection $items, string $day): array {
                return [
                    'day' => $day,
                    'posts' => $items->count(),
                    'postsWithMedia' => $items->where('hasMedia', true)->count(),
                    'postsWithLinks' => $items->where('hasLinks', true)->count(),
                    'replies' => $this->reactionTotal($items, 'replyCount'),
                    'reposts' => $this->reactionTotal($items, 'repostCount'),
                    'likes' => $this->reactionTotal($items, 'likeCount'),
                    'quotes' => $this->reactionTotal($items, 'quoteCount'),
                ];
            })
            ->sortBy('day')
            ->values()
            ->all();
    }

    /** @param  Collection<int, array<string, mixed>>  $posts */
    private function reactionTotal(Collection $posts, string $metric): ?int
    {
        $total = 0;
        foreach ($posts as $post) {
            // Scheduled collection distinguishes unknown reaction counts from zero.
            if (array_key_exists($metric, $post) && $post[$metric] === null) {
                return null;
            }
            $total += (int) ($post[$metric] ?? 0);
        }

        return $total;
    }

    /**
     * @param  Collection<int, mixed>  $values
     * @return array<int, array<string, mixed>>
     */
    private function countScalarValues(Collection $values, string $key): array
    {
        return $values
            ->map(fn (mixed $value): string => trim((string) $value))
            ->filter()
            ->countBy()
            ->sortDesc()
            ->take(self::TOP_VALUES_LIMIT)
            ->map(fn (int $count, string $value): array => [
                $key => $value,
                'count' => $count,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $posts
     * @return array<int, array<string, mixed>>
     */
    private function buildTopAuthors(Collection $posts): array
    {
        return $posts
            ->groupBy('author.did')
            ->map(function (Collection $items): array {
                /** @var array<string, mixed> $author */
                $author = (array) ($items->first()['author'] ?? []);

                return [
                    ...$author,
                    'count' => $items->count(),
                ];
            })
            ->sortByDesc('count')
            ->take(self::TOP_VALUES_LIMIT)
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $posts
     * @return array<int, array<string, mixed>>
     */
    private function buildTopMentions(Collection $posts): array
    {
        return $this->topMentionCounts($posts)
            ->map(fn (int $count, string $did): array => [
                'did' => $did,
                'count' => $count,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $posts
     * @return Collection<string, int>
     */
    public function topMentionCounts(Collection $posts): Collection
    {
        return $posts
            ->pluck('mentions')
            ->flatten(1)
            ->map(fn (mixed $value): string => trim((string) $value))
            ->filter()
            ->countBy()
            ->sortDesc()
            ->take(self::TOP_VALUES_LIMIT);
    }

    /**
     * @param  array<string, mixed>|null  $profile
     */
    private function buildResolvedTarget(string $mode, ?array $profile, string $target): string
    {
        if ($mode === 'account') {
            return (string) ($profile['handle'] ?? $profile['did'] ?? $target);
        }

        return '#'.(string) ($profile['name'] ?? ltrim(trim($target), '#'));
    }
}
