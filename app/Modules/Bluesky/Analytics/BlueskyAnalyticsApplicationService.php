<?php

namespace App\Modules\Bluesky\Analytics;

use App\Exceptions\Public\PublicResourceNotFoundException;
use App\Modules\Bluesky\Analytics\Contracts\BlueskyAnalyticsApplicationServiceInterface;
use App\Modules\Bluesky\Core\Contracts\BlueskyGatewayInterface;
use App\Modules\Bluesky\DTO\Request\BlueskyAnalyticsQueryDTO;
use App\Modules\Bluesky\DTO\Result\BlueskyAnalyticsResultDTO;
use App\Modules\Bluesky\Presenters\BlueskyActorPresenter;
use App\Modules\Bluesky\Presenters\BlueskyPostPresenter;
use App\Modules\Bluesky\Support\BlueskyActorResolver;
use App\Support\Reports\SocialPostCollector;
use Illuminate\Support\Collection;

final class BlueskyAnalyticsApplicationService implements BlueskyAnalyticsApplicationServiceInterface
{
    public function __construct(
        private readonly BlueskyGatewayInterface $gateway,
        private readonly BlueskyPostPresenter $postPresenter,
        private readonly BlueskyActorPresenter $actorPresenter,
        private readonly BlueskyActorResolver $actorResolver,
        private readonly BlueskyAnalyticsReportBuilder $reportBuilder,
        private readonly SocialPostCollector $collector,
    ) {}

    public function summary(BlueskyAnalyticsQueryDTO $query): BlueskyAnalyticsResultDTO
    {
        return $query->mode === 'hashtag'
            ? $this->buildHashtagSummary($query)
            : $this->buildAccountSummary($query);
    }

    private function buildAccountSummary(BlueskyAnalyticsQueryDTO $query): BlueskyAnalyticsResultDTO
    {
        $profile = $this->actorResolver->resolve($query->target, $query->resolve);
        $actor = (string) ($profile['handle'] ?? $profile['did'] ?? '');

        if ($actor === '') {
            throw new PublicResourceNotFoundException('errors.api.bluesky.account_not_found', 'bluesky_account_not_found');
        }

        [$posts, $pagesLoaded] = $this->collector->collect(
            $query->pages,
            $query->dateFrom,
            $query->dateTo,
            fn (?string $cursor): ?array => $this->authorPage($actor, $query->limit, $cursor),
        );

        return $this->reportBuilder->build(
            mode: 'account',
            target: $query->target,
            profile: $profile,
            posts: $posts,
            pagesRequested: $query->pages,
            pagesLoaded: $pagesLoaded,
            topMentions: $this->buildTopMentions(collect($posts)),
        );
    }

    private function buildHashtagSummary(BlueskyAnalyticsQueryDTO $query): BlueskyAnalyticsResultDTO
    {
        $tag = ltrim(trim($query->target), '#');

        if ($tag === '') {
            throw new PublicResourceNotFoundException('errors.api.bluesky.hashtag_not_found', 'bluesky_hashtag_not_found');
        }

        [$posts, $pagesLoaded] = $this->collector->collect(
            $query->pages,
            $query->dateFrom,
            $query->dateTo,
            fn (?string $cursor): array => $this->tagPage($tag, $query->limit, $cursor),
        );

        return $this->reportBuilder->build(
            mode: 'hashtag',
            target: $query->target,
            profile: [
                'id' => strtolower($tag),
                'name' => $tag,
                'url' => sprintf('https://bsky.app/search?q=%s', rawurlencode('#'.$tag)),
                'history' => [],
            ],
            posts: $posts,
            pagesRequested: $query->pages,
            pagesLoaded: $pagesLoaded,
            topMentions: $this->buildTopMentions(collect($posts)),
        );
    }

    private function authorPage(string $actor, int $limit, ?string $cursor): ?array
    {
        $payload = $this->gateway->getAuthorFeed($actor, $limit, $cursor);
        $posts = collect($payload['feed'] ?? [])
            ->pluck('post')
            ->filter(fn (mixed $post): bool => is_array($post) && $post !== [])
            ->map(fn (array $post): array => $this->postPresenter->present($post));

        return $posts->isEmpty() ? null : [$posts, $payload['cursor'] ?? null];
    }

    private function tagPage(string $tag, int $limit, ?string $cursor): array
    {
        $payload = $this->gateway->searchPosts(array_filter([
            'q' => $tag, 'sort' => 'latest', 'limit' => $limit, 'cursor' => $cursor,
        ], static fn (mixed $value): bool => $value !== null));

        $posts = collect($payload['posts'] ?? [])
            ->map(fn (array $item): array => $this->postPresenter->present($item))
            ->filter(fn (array $post): bool => collect($post['hashtags'] ?? [])
                ->map(fn (mixed $value): string => mb_strtolower(ltrim((string) $value, '#')))
                ->containsStrict(mb_strtolower($tag)));

        return [$posts, $payload['cursor'] ?? null];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $posts
     * @return array<int, array<string, mixed>>
     */
    private function buildTopMentions(Collection $posts): array
    {
        $topMentionCounts = $this->reportBuilder->topMentionCounts($posts);

        if ($topMentionCounts->isEmpty()) {
            return [];
        }

        $profiles = collect($this->gateway->getProfiles($topMentionCounts->keys()->all())['profiles'] ?? [])
            ->map(fn (array $item): array => $this->actorPresenter->present($item))
            ->keyBy(fn (array $item): string => (string) ($item['did'] ?? ''));

        return $topMentionCounts
            ->map(function (int $count, string $did) use ($profiles): array {
                $profile = (array) ($profiles->get($did) ?? []);

                return [
                    'did' => $did,
                    'handle' => (string) ($profile['handle'] ?? ''),
                    'displayName' => (string) ($profile['displayName'] ?? ''),
                    'url' => (string) ($profile['url'] ?? ''),
                    'count' => $count,
                ];
            })
            ->values()
            ->all();
    }
}
