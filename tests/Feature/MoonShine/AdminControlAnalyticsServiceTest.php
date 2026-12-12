<?php

declare(strict_types=1);

namespace Tests\Feature\MoonShine;

use App\Models\User;
use App\MoonShine\Support\AdminControlAnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdminControlAnalyticsServiceTest extends TestCase
{
    use RefreshDatabase;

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
