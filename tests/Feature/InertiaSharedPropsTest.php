<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SystemDatabaseNotification;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class InertiaSharedPropsTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_limit_does_not_truncate_the_unread_count(): void
    {
        config()->set('notifications.preview_limit', 1);
        $user = User::factory()->create();
        $user->notify(new SystemDatabaseNotification(['title' => 'First']));
        $this->travel(1)->second();
        $user->notify(new SystemDatabaseNotification(['title' => 'Second']));

        $this->actingAs($user)->get(route('shifr'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.notifications.unreadCount', 2)
            ->has('auth.notifications.items', 1)
            ->where('auth.notifications.items.0.title', 'Second'));
    }

    public function test_json_requests_skip_inertia_access_and_notification_queries(): void
    {
        $this->actingAs(User::factory()->create());
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (preg_match('/\b(user_subscriptions|feature_usage_daily|notifications)\b/i', $query->sql)) {
                $queries[] = $query->sql;
            }
        });

        $this->postJson(route('shifr.hash'), ['text' => 'sample'])->assertOk();
        $this->assertSame([], $queries);

        $this->get(route('shifr'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.access.plan', 'free')
            ->has('auth.access.features')
            ->where('auth.notifications.unreadCount', 0)
            ->where('auth.notifications.items', []));
        $this->assertNotEmpty($queries);
    }
}
