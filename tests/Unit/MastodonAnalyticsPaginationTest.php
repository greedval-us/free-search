<?php

namespace Tests\Unit;

use App\Modules\Mastodon\Analytics\MastodonAnalyticsApplicationService;
use App\Modules\Mastodon\Core\Contracts\MastodonGatewayInterface;
use App\Modules\Mastodon\DTO\Request\MastodonAnalyticsQueryDTO;
use Tests\TestCase;

class MastodonAnalyticsPaginationTest extends TestCase
{
    public function test_an_empty_source_page_does_not_count_or_advance_the_cursor(): void
    {
        $gateway = $this->mock(MastodonGatewayInterface::class);
        $gateway->shouldReceive('search')->once()->andReturn(['hashtags' => []]);
        $gateway->shouldReceive('tagTimeline')->once()->with('news', 5, null)
            ->andReturn(['items' => [], 'pagination' => ['nextMaxId' => '101']]);

        $result = app(MastodonAnalyticsApplicationService::class)->summary(
            new MastodonAnalyticsQueryDTO('hashtag', '#news', 5, 3)
        );

        $this->assertSame(0, $result->meta['pagesLoaded']);
        $this->assertSame(0, $result->summary['postsCount']);
    }

    public function test_repeated_max_id_stops_collection_and_duplicate_statuses_do_not_inflate_totals(): void
    {
        $gateway = $this->mock(MastodonGatewayInterface::class);
        $gateway->shouldReceive('search')->once()->andReturn(['accounts' => [['id' => '7', 'acct' => 'alice']]]);
        $first = ['id' => '101', 'created_at' => '2026-10-10T12:00:00Z', 'favourites_count' => 3];
        $second = ['id' => '100', 'created_at' => '2026-10-10T10:00:00Z', 'favourites_count' => 2];
        $old = ['id' => '99', 'created_at' => '2026-10-08T10:00:00Z', 'favourites_count' => 12];
        $gateway->shouldReceive('accountStatuses')->once()->with('7', 5, null)
            ->andReturn(['items' => [$first], 'pagination' => ['nextMaxId' => '101']]);
        $gateway->shouldReceive('accountStatuses')->once()->with('7', 5, '101')
            ->andReturn(['items' => [$first, $second, $old], 'pagination' => ['nextMaxId' => '101']]);

        $result = app(MastodonAnalyticsApplicationService::class)->summary(
            new MastodonAnalyticsQueryDTO('account', 'alice', 5, 3, '2026-10-10', '2026-10-10')
        );

        $this->assertSame(2, $result->meta['pagesLoaded']);
        $this->assertSame(2, $result->summary['postsCount']);
        $this->assertSame(5, $result->summary['totalFavourites']);
        $this->assertSame(['101', '100'], array_column($result->topPosts, 'id'));
    }
}
