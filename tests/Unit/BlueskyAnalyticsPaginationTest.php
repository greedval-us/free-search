<?php

namespace Tests\Unit;

use App\Modules\Bluesky\Analytics\BlueskyAnalyticsApplicationService;
use App\Modules\Bluesky\Core\Contracts\BlueskyGatewayInterface;
use App\Modules\Bluesky\DTO\Request\BlueskyAnalyticsQueryDTO;
use Tests\TestCase;

class BlueskyAnalyticsPaginationTest extends TestCase
{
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
