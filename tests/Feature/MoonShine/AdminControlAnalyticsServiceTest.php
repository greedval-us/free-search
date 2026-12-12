<?php

declare(strict_types=1);

namespace Tests\Feature\MoonShine;

use App\Models\FailedJob;
use App\Models\QueueJob;
use App\Models\User;
use App\MoonShine\Support\AdminControlAnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Factory;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class AdminControlAnalyticsServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set([
            'queue.default' => 'database',
            'queue.connections.database.connection' => null,
            'queue.connections.database.table' => 'jobs',
            'queue.failed.driver' => 'database-uuids',
            'admin_panel.dashboard.queue_paths' => [],
        ]);
    }

    public function test_shared_sql_storage_and_redis_queue_aliases_are_counted_only_once(): void
    {
        config()->set([
            'admin_panel.dashboard.queue_paths' => ['site_intel_reports.queue', 'telegram_tracking.queue', 'news_media_reports.queue'],
            'site_intel_reports.queue.connection' => 'site-intel-reports-database',
            'queue.connections.site-intel-reports-database.connection' => config('database.default'),
            'queue.connections.site-intel-reports-database.table' => 'jobs',
            'telegram_tracking.queue.connection' => 'redis',
            'telegram_tracking.queue.name' => 'shared',
            'news_media_reports.queue.connection' => 'news-media-reports-redis',
            'news_media_reports.queue.name' => 'shared',
        ]);
        DB::table('jobs')->insert([
            'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
            'available_at' => now()->timestamp, 'created_at' => now()->timestamp,
        ]);
        $queue = Mockery::mock(Queue::class);
        $queue->shouldReceive('size')->once()->with('shared')->andReturn(9);
        $queue->shouldReceive('pendingSize')->once()->with('shared')->andReturn(5);
        $queue->shouldReceive('reservedSize')->once()->with('shared')->andReturn(2);
        $this->mock(Factory::class)->shouldReceive('connection')->once()->with('redis')->andReturn($queue);

        $snapshot = app(AdminControlAnalyticsService::class)->snapshot();
        $this->assertSame(10, $snapshot['queue_jobs_total']);
        $this->assertSame(6, $snapshot['queue_jobs_ready']);
        $this->assertSame(2, $snapshot['queue_jobs_in_progress']);
    }

    public function test_admin_sql_resources_use_the_configured_database_and_tables(): void
    {
        config()->set([
            'queue.connections.database.connection' => 'operations',
            'queue.connections.database.table' => 'custom_jobs',
            'queue.failed.database' => 'archive',
            'queue.failed.table' => 'custom_failures',
        ]);

        $this->assertSame('custom_jobs', (new QueueJob)->getTable());
        $this->assertSame('operations', (new QueueJob)->getConnectionName());
        $this->assertSame('custom_failures', (new FailedJob)->getTable());
        $this->assertSame('archive', (new FailedJob)->getConnectionName());
    }

    public function test_inaccessible_backend_does_not_masquerade_as_an_empty_queue(): void
    {
        config()->set('queue.default', 'redis');
        $this->mock(Factory::class)->shouldReceive('connection')->once()->with('redis')
            ->andThrow(new RuntimeException('unavailable'));

        $analytics = app(AdminControlAnalyticsService::class);
        $snapshot = $analytics->snapshot();
        $this->assertNull($snapshot['queue_jobs_total']);
        $this->assertNull($snapshot['queue_jobs_ready']);
        $this->assertNull($snapshot['queue_jobs_in_progress']);
        $this->assertSame(0, $snapshot['failed_jobs_24h']);
        $this->assertSame('warning', $analytics->healthStatus($snapshot));
        $this->assertStringContainsString(__('admin_dashboard.visual.unavailable'), view(
            'moonshine.dashboard.control-overview', compact('snapshot'),
        )->render());
    }

    public function test_unsupported_backends_report_unknown_instead_of_querying_stale_sql_data(): void
    {
        config()->set(['queue.default' => 'sync', 'queue.failed.driver' => 'null']);
        $this->mock(Factory::class)->shouldNotReceive('connection');
        $analytics = app(AdminControlAnalyticsService::class);
        $snapshot = $analytics->snapshot();
        $this->assertNull($snapshot['queue_jobs_ready']);
        $this->assertNull($snapshot['failed_jobs_total']);
        $this->assertNull($snapshot['failed_jobs_24h']);
        $this->assertSame('warning', $analytics->healthStatus($snapshot));
    }

    public function test_empty_snapshot_has_integer_counts_and_a_float_average(): void
    {
        $snapshot = app(AdminControlAnalyticsService::class)->snapshot();

        $this->assertSame(0.0, $snapshot['avg_response_ms_24h']);
        unset($snapshot['avg_response_ms_24h']);
        $this->assertCount(26, $snapshot);
        foreach ($snapshot as $name => $value) {
            $this->assertSame(0, $value, $name);
        }
    }

    public function test_snapshot_preserves_distinct_counts_and_window_boundaries_in_seven_queries(): void
    {
        $now = CarbonImmutable::parse('2026-10-10 12:00:00', config('app.timezone'));
        $this->travelTo($now);
        $day = $now->subDay();
        $week = $now->subDays(7);
        $month = $now->subDays(30);
        $first = User::factory()->create(['created_at' => $day]);
        $second = User::factory()->create(['created_at' => $week]);
        $third = User::factory()->create(['created_at' => $month, 'is_blocked' => true]);
        $fourth = User::factory()->create(['created_at' => $month->subSecond()]);

        foreach ([
            [$first, 'plus', 'active', $day, $now->addDay()],
            [$first, 'plus', 'active', $now, $now->addDay()],
            [$first, 'pro', 'active', $now, $now->addDay()],
            [$second, 'plus', 'active', $now, $now->addDay()],
            [$third, 'pro', 'active', $day, $now],
            [$third, 'plus', 'active', $now->addSecond(), $now->addDay()],
            [$third, 'plus', 'canceled', $day, $now->addDay()],
            [$fourth, 'free', 'active', $day, $now->addDay()],
        ] as [$user, $plan, $status, $starts, $ends]) {
            DB::table('user_subscriptions')->insert([
                'user_id' => $user->id, 'plan' => $plan, 'status' => $status,
                'starts_at' => $starts, 'ends_at' => $ends,
            ]);
        }

        foreach ([
            [$first->id, $now, 'telegram', 400, 10.0],
            [$first->id, $day, 'telegram', 499, 20.0],
            [null, $day, '', 500, null],
            [null, $day, null, 599, 2.0],
            [$first->id, $day->subSecond(), 'youtube', 500, 500.0],
            [$second->id, $week, 'youtube', 200, null],
            [$third->id, $week->subSecond(), 'youtube', 200, null],
            [$third->id, $month, 'bluesky', 200, null],
            [$fourth->id, $month->subSecond(), 'mastodon', 200, null],
        ] as [$userId, $created, $module, $status, $responseTime]) {
            DB::table('request_logs')->insert([
                'user_id' => $userId, 'method' => 'GET', 'path' => '/', 'created_at' => $created,
                'module_key' => $module, 'status_code' => $status, 'response_time' => $responseTime,
            ]);
        }

        foreach ([[null, $now], [0, $day], [null, $now->addSecond()], [$day->timestamp, $now]] as [$reserved, $available]) {
            DB::table('jobs')->insert([
                'queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => $reserved,
                'available_at' => $available->timestamp, 'created_at' => $day->timestamp,
            ]);
        }
        foreach ([$day, $day->subSecond()] as $failed) {
            DB::table('failed_jobs')->insert([
                'uuid' => (string) Str::uuid(), 'queue' => 'default', 'connection' => 'database',
                'payload' => '{}', 'exception' => 'failure', 'failed_at' => $failed,
            ]);
        }
        foreach ([
            ['running', null], ['completed', $day], ['completed', $now], ['failed', $day],
            ['failed', $day->subSecond()], ['stopped', $now],
        ] as [$status, $finished]) {
            DB::table('parser_runs')->insert([
                'run_id' => (string) Str::uuid(), 'user_id' => $first->id, 'module' => 'telegram',
                'status' => $status, 'file_path' => 'test.json', 'finished_at' => $finished,
            ]);
        }

        $analytics = app(AdminControlAnalyticsService::class);
        DB::enableQueryLog();
        try {
            $snapshot = $analytics->snapshot();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $this->assertSame([
            'users_total' => 4,
            'users_registered_24h' => 1,
            'users_registered_7d' => 2,
            'users_registered_30d' => 3,
            'users_paid_total' => 3,
            'users_paid_active' => 2,
            'users_plus_active' => 2,
            'users_pro_active' => 1,
            'users_blocked' => 1,
            'users_active_24h' => 1,
            'users_active_7d' => 2,
            'requests_total' => 9,
            'requests_24h' => 4,
            'requests_7d' => 6,
            'requests_30d' => 8,
            'errors_4xx_24h' => 2,
            'errors_5xx_24h' => 2,
            'queue_jobs_total' => 4,
            'queue_jobs_ready' => 2,
            'queue_jobs_in_progress' => 1,
            'failed_jobs_total' => 2,
            'failed_jobs_24h' => 1,
            'parser_runs_active' => 1,
            'parser_runs_completed_24h' => 2,
            'parser_runs_failed_24h' => 1,
            'modules_used_30d' => 3,
            'avg_response_ms_24h' => 10.67,
        ], $snapshot);
        $this->assertCount(7, $queries);
        $this->assertCount(2, array_filter($queries, static fn (array $query): bool => str_contains($query['query'], 'request_logs')));
    }
}
