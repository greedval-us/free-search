<?php

namespace Tests\Unit;

use App\Exceptions\Public\ExternalServiceRequestException;
use App\Exceptions\Public\ExternalServiceUnavailableException;
use App\Modules\Bluesky\Analytics\Reports\PublicBlueskyReportClient;
use App\Modules\Bluesky\Analytics\Reports\ScheduledBlueskyAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class BlueskyReportBudgetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->freezeTime();
        config([
            'bluesky_analytics_reports.http.timeout_seconds' => 6,
            'bluesky_analytics_reports.http.connect_timeout_seconds' => 4,
            'bluesky_analytics_reports.http.attempts' => 2,
            'bluesky_analytics_reports.http.retry_delay_milliseconds' => 0,
            'bluesky_analytics_reports.queue.timeout' => 12,
            'bluesky_analytics_reports.http.completion_reserve_seconds' => 5,
        ]);
    }

    public function test_retry_and_pagination_share_the_original_deadline(): void
    {
        $limits = [];
        Http::fake(function (Request $request, array $options) use (&$limits) {
            $limits[] = [(int) $options['timeout'], (int) $options['connect_timeout']];
            if (count($limits) === 1) {
                $this->travel(4)->seconds();

                return Http::response([], 503);
            }
            if (count($limits) === 2) {
                $this->travel(1)->second();

                return Http::response(['profiles' => [[
                    'did' => 'did:plc:abcdefghijklmnopqrstuvwx',
                    'handle' => 'example.bsky.social',
                ]]]);
            }

            $this->travel(2)->seconds();

            return Http::response(['feed' => [], 'cursor' => 'another-page']);
        });

        try {
            app(ScheduledBlueskyAnalytics::class)->build(
                'example.bsky.social', CarbonImmutable::now()->subDay(), CarbonImmutable::now(), 'UTC',
            );
            $this->fail('An exhausted request budget must not return a partial report.');
        } catch (ExternalServiceUnavailableException $exception) {
            $this->assertSame('bluesky_unavailable', $exception->errorCode());
            $this->assertSame([[6, 4], [3, 3], [2, 2]], $limits);
            Http::assertSentCount(3);
        }
    }

    public function test_permanent_errors_are_not_retried(): void
    {
        Http::fake(['*' => Http::response([], 400)]);
        try {
            app(PublicBlueskyReportClient::class)->getProfiles(['example.bsky.social'], CarbonImmutable::now()->addMinute());
            $this->fail('An invalid request cannot produce a report.');
        } catch (ExternalServiceRequestException $exception) {
            $this->assertSame('bluesky_request_failed', $exception->errorCode());
            Http::assertSentCount(1);
        }
    }
}
