<?php

declare(strict_types=1);

namespace Tests\Feature\MoonShine;

use App\Models\SubscriptionActivationToken;
use App\Models\User;
use App\Models\UserSubscription;
use App\MoonShine\Resources\AppUser\AppUserResource;
use App\MoonShine\Resources\ParserRun\ParserRunResource;
use App\MoonShine\Resources\SubscriptionActivationToken\SubscriptionActivationTokenResource;
use App\MoonShine\Support\AdminRole;
use App\Support\Access\Enums\AccountPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use MoonShine\Laravel\Models\MoonshineUser;
use MoonShine\Laravel\Models\MoonshineUserRole;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AdminPanelAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('moonshine.access.enforce_ip_allowlist', false);
    }

    #[Test]
    public function developer_sees_the_dashboard_and_operations_but_not_user_management(): void
    {
        $developer = $this->staff(AdminRole::Developer);
        $this->actingAs($developer, 'moonshine');

        $this->get(route('moonshine.index'))
            ->assertOk()
            ->assertSee(__('admin_dashboard.hero.title'))
            ->assertSee(__('admin_panel.resources.parser_runs'))
            ->assertDontSee(__('admin_panel.resources.registered_users'));

        $this->get($this->resourceUrl(ParserRunResource::class))->assertOk();
        $this->get($this->resourceUrl(AppUserResource::class))->assertForbidden();
    }

    #[Test]
    public function analyst_can_read_product_data_but_cannot_open_edit_forms(): void
    {
        $analyst = $this->staff(AdminRole::Analyst);
        $this->actingAs($analyst, 'moonshine');

        $this->get($this->resourceUrl(AppUserResource::class))->assertOk();

        $user = User::factory()->create();

        $this->get(app(AppUserResource::class)->getFormPageUrl($user->getKey()))
            ->assertForbidden();
    }

    #[Test]
    public function token_status_filters_use_the_redemption_date_and_respect_expiration_and_plan(): void
    {
        $available = SubscriptionActivationToken::query()->create(['plan' => 'plus']);
        $used = SubscriptionActivationToken::query()->create(['plan' => 'plus', 'used_at' => now()]);
        SubscriptionActivationToken::query()->create(['plan' => 'pro', 'used_at' => now()]);
        SubscriptionActivationToken::query()->create(['plan' => 'plus', 'expires_at' => now()->subDay()]);

        $this->actingAs($this->staff(AdminRole::Admin), 'moonshine');
        $url = route('moonshine.crud.index', ['resourceUri' => app(SubscriptionActivationTokenResource::class)->getUriKey()]);
        $this->getJson($url.'?'.http_build_query(['filter' => ['token_status' => 'used', 'plan' => 'plus']]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $used->id);
        $this->getJson($url.'?'.http_build_query(['filter' => ['token_status' => 'available']]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $available->id);
        $this->getJson($url.'?'.http_build_query(['filter' => ['token_status' => '']]))
            ->assertOk()->assertJsonCount(4, 'data');
    }

    #[Test]
    public function paid_user_tag_only_includes_current_plus_and_pro_subscriptions(): void
    {
        User::factory()->create();
        $paid = [];
        foreach ([AccountPlan::Free, AccountPlan::Plus, AccountPlan::Pro] as $plan) {
            $user = User::factory()->create();
            $user->subscriptions()->create([
                'plan' => $plan->value,
                'status' => UserSubscription::STATUS_ACTIVE,
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addDay(),
            ]);
            if ($plan !== AccountPlan::Free) {
                $paid[] = $user->id;
            }
        }
        User::factory()->create()->subscriptions()->create([
            'plan' => AccountPlan::Plus->value,
            'status' => UserSubscription::STATUS_ACTIVE,
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
        ]);

        $this->actingAs($this->staff(AdminRole::Admin), 'moonshine');
        $url = route('moonshine.crud.index', ['resourceUri' => app(AppUserResource::class)->getUriKey()]);
        $response = $this->getJson($url.'?query-tag='.Str::slug(__('admin_panel.tags.paid_users')))->assertOk();
        self::assertEqualsCanonicalizing($paid, array_column($response->json('data'), 'id'));
    }

    #[Test]
    public function staff_member_with_unknown_role_cannot_open_the_dashboard(): void
    {
        $role = MoonshineUserRole::query()->create(['name' => 'Legacy']);
        $staff = MoonshineUser::query()->create([
            'moonshine_user_role_id' => $role->getKey(),
            'name' => 'Legacy staff member',
            'email' => 'legacy@example.test',
            'password' => Hash::make('password'),
        ]);

        $this->actingAs($staff, 'moonshine')
            ->get(route('moonshine.index'))
            ->assertForbidden();
    }

    /**
     * @param  class-string  $resourceClass
     */
    private function resourceUrl(string $resourceClass): string
    {
        return app($resourceClass)->getUrl();
    }

    private function staff(AdminRole $role): MoonshineUser
    {
        $roleModel = MoonshineUserRole::query()->firstOrCreate([
            'name' => $role->databaseName(),
        ]);

        return MoonshineUser::query()->create([
            'moonshine_user_role_id' => $roleModel->getKey(),
            'name' => $role->databaseName(),
            'email' => $role->value.'@example.test',
            'password' => Hash::make('password'),
        ]);
    }
}
