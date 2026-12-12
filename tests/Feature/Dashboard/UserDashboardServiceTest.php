<?php

namespace Tests\Feature\Dashboard;

use App\Models\RequestLog;
use App\Models\User;
use App\Services\Dashboard\UserDashboardService;
use App\Support\Dashboard\DashboardModuleRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class UserDashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_windows_and_module_rankings_share_four_log_queries(): void
    {
        $now = CarbonImmutable::parse('2026-10-10 12:00:00', config('app.timezone'));
        $this->travelTo($now);
        $user = User::factory()->create();
        $user->modulePins()->create(['module_key' => 'youtube']);
        $week = $now->startOfDay()->subDays(6);
        $month = $now->startOfDay()->subDays(29);

        $this->log($user, 'telegram', $month->subSecond());
        $this->log($user, 'youtube', $month);
        $this->log($user, 'telegram', $week->subSecond());
        $first = $this->log($user, 'youtube', $week);
        $second = $this->log($user, 'telegram', $now);
        $third = $this->log($user, 'youtube', $now);
        $this->log(User::factory()->create(), 'telegram', $now);
        $this->log($user, 'youtube', $now->addDay());

        DB::enableQueryLog();
        try {
            $dashboard = app(UserDashboardService::class)->build($user, ['period' => '7d']);
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $from = 'from '.DB::getQueryGrammar()->wrapTable('request_logs');
        $this->assertCount(4, array_filter($queries, static fn (array $query): bool => str_contains($query['query'], $from)));
        $this->assertSame([
            'total_actions' => 6,
            'actions_last_7_days' => 3,
            'actions_last_30_days' => 5,
            'active_days_last_30_days' => 4,
        ], $dashboard['summary']);
        $this->assertSame([1, 0, 0, 0, 0, 0, 2], array_column($dashboard['chart'], 'count'));
        $this->assertSame([$third->id, $second->id, $first->id], array_column($dashboard['activity_feed'], 'request_log_id'));
        $this->assertSame(['key' => 'telegram', 'total' => 3], $dashboard['favorite_module']);
        $this->assertSame(['youtube', 'telegram'], array_column($dashboard['modules'], 'key'));
        $this->assertTrue($dashboard['modules'][0]['is_pinned']);
        $this->assertSame(route('youtube', absolute: false), $dashboard['modules'][0]['url']);

        $default = app(UserDashboardService::class)->build($user);
        $this->assertCount(5, $default['activity_feed']);
        $this->assertSame($dashboard['summary'], $default['summary']);
    }

    public function test_explicit_dates_override_the_feed_period_without_changing_the_chart(): void
    {
        $user = User::factory()->create();
        $day = CarbonImmutable::today()->subDays(40);
        $this->log($user, 'youtube', $day->subSecond());
        $item = $this->log($user, 'youtube', $day->endOfDay());
        $this->log($user, 'youtube', $day->addDay());

        $dashboard = app(UserDashboardService::class)->build($user, [
            'date_from' => $day->toDateString(),
            'date_to' => $day->toDateString(),
        ]);

        $this->assertSame([$item->id], array_column($dashboard['activity_feed'], 'request_log_id'));
        $this->assertSame(0, array_sum(array_column($dashboard['chart'], 'count')));
        $this->assertSame(0, $dashboard['summary']['active_days_last_30_days']);
    }

    public function test_an_empty_dashboard_has_no_favorite_and_uses_only_registered_routes(): void
    {
        $dashboard = app(UserDashboardService::class)->build(User::factory()->create());
        $this->assertNull($dashboard['favorite_module']);
        $this->assertSame([], $dashboard['modules']);
        $this->assertSame(0, $dashboard['summary']['total_actions']);
        $registry = app(DashboardModuleRegistry::class);
        foreach ($dashboard['available_modules'] as $key) {
            $this->assertSame(route($key, absolute: false), $registry->resolveUrl($key));
        }
        $this->assertSame(route('dashboard', absolute: false), $registry->resolveUrl('settings.profile'));
    }

    private function log(User $user, string $module, CarbonImmutable $time): RequestLog
    {
        return $user->requestLogs()->create([
            'method' => 'GET',
            'path' => $module.'/search',
            'route_name' => $module.'.search',
            'module_key' => $module,
            'query_preview' => 'Query',
            'created_at' => $time,
        ]);
    }
}
