<?php

namespace Tests\Unit;

use App\Modules\Bluesky\Analytics\BlueskyAnalyticsApplicationService;
use App\Modules\Bluesky\Core\Contracts\BlueskyGatewayInterface;
use App\Modules\Bluesky\DTO\Request\BlueskyAnalyticsQueryDTO;
use Tests\TestCase;

class BlueskyAnalyticsPaginationTest extends TestCase
{
    public function test_author_feed_stops_on_cursor_cycles_and_counts_overlapping_posts_once(): void
    {
        $gateway = $this->mock(BlueskyGatewayInterface::class);
        $actor = 'example.bsky.social';
        $gateway->shouldReceive('getProfiles')->once()->with([$actor])
            ->andReturn(['profiles' => [['handle' => $actor, 'did' => 'did:plc:alice']]]);
        $first = ['post' => ['uri' => 'at://did:plc:alice/app.bsky.feed.post/first', 'likeCount' => 4]];
        $second = ['post' => ['uri' => 'at://did:plc:alice/app.bsky.feed.post/second', 'likeCount' => 2]];
        $gateway->shouldReceive('getAuthorFeed')->once()->with($actor, 5, null)
            ->andReturn(['feed' => [$first], 'cursor' => 'a']);
        $gateway->shouldReceive('getAuthorFeed')->once()->with($actor, 5, 'a')
            ->andReturn(['feed' => [$first, $second], 'cursor' => 'b']);
        $gateway->shouldReceive('getAuthorFeed')->once()->with($actor, 5, 'b')
            ->andReturn(['feed' => [$first, $second], 'cursor' => 'a']);

        $result = app(BlueskyAnalyticsApplicationService::class)->summary(
            new BlueskyAnalyticsQueryDTO('account', $actor, 5, 5)
        );

        $this->assertSame(3, $result->meta['pagesLoaded']);
        $this->assertSame(2, $result->summary['postsCount']);
        $this->assertSame(6, $result->summary['totalLikes']);
        $this->assertCount(2, $result->topPosts);
    }

    public function test_an_empty_author_feed_ends_collection_even_when_the_source_includes_a_cursor(): void
    {
        $gateway = $this->mock(BlueskyGatewayInterface::class);
        $actor = 'example.bsky.social';
        $gateway->shouldReceive('getProfiles')->once()->with([$actor])
            ->andReturn(['profiles' => [['handle' => $actor, 'did' => 'did:plc:alice']]]);
        $gateway->shouldReceive('getAuthorFeed')->once()->with($actor, 5, null)
            ->andReturn(['feed' => [], 'cursor' => 'next']);

        $result = app(BlueskyAnalyticsApplicationService::class)->summary(
            new BlueskyAnalyticsQueryDTO('account', $actor, 5, 3)
        );

        $this->assertSame(0, $result->meta['pagesLoaded']);
        $this->assertSame(0, $result->summary['postsCount']);
    }

    public function test_hashtag_search_continues_after_a_filtered_page_and_stops_on_a_repeated_cursor(): void
    {
        $gateway = $this->mock(BlueskyGatewayInterface::class);
        $params = ['q' => 'news', 'sort' => 'latest', 'limit' => 5];
        $gateway->shouldReceive('searchPosts')->once()->with($params)->andReturn([
            'posts' => [['record' => ['text' => 'news without a hashtag']]],
            'cursor' => 'second',
        ]);
        $gateway->shouldReceive('searchPosts')->once()->with([...$params, 'cursor' => 'second'])->andReturn([
            'posts' => [[
                'uri' => 'at://did:plc:alpha/app.bsky.feed.post/matching',
                'record' => ['facets' => [['features' => [['tag' => 'News']]]]],
            ]],
            'cursor' => 'second',
        ]);

        $result = app(BlueskyAnalyticsApplicationService::class)->summary(
            new BlueskyAnalyticsQueryDTO('hashtag', '#news', 5, 3)
        );

        $this->assertSame(2, $result->meta['pagesLoaded']);
        $this->assertSame(1, $result->summary['postsCount']);
        $this->assertSame('at://did:plc:alpha/app.bsky.feed.post/matching', $result->topPosts[0]['id']);
    }

    public function test_filtered_pages_still_count_towards_the_requested_page_limit(): void
    {
        $gateway = $this->mock(BlueskyGatewayInterface::class);
        $gateway->shouldReceive('searchPosts')->once()->andReturn(['posts' => [], 'cursor' => 'next']);

        $result = app(BlueskyAnalyticsApplicationService::class)->summary(
            new BlueskyAnalyticsQueryDTO('hashtag', 'news', 5, 1)
        );

        $this->assertSame(1, $result->meta['pagesLoaded']);
        $this->assertSame(0, $result->summary['postsCount']);
    }
}
