<?php

namespace Tests\Unit;

use App\Http\Requests\Telegram\TelegramAnalyticsRequest;
use App\Http\Requests\Telegram\TelegramTrackingRequest;
use App\Modules\Telegram\Core\Contracts\TelegramGatewayInterface;
use App\Modules\Telegram\Support\TelegramConfig;
use App\Modules\Telegram\Support\TelegramConfigFactory;
use App\Modules\Telegram\Tracking\TrackingConfig;
use App\Modules\Telegram\Tracking\TrackingPresenter;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

final class TelegramConfigurationTest extends TestCase
{
    public function test_partial_profile_overrides_and_custom_weights_are_available_to_validation(): void
    {
        $config = (new TelegramConfigFactory)->make(['analytics' => ['score_profiles' => [
            'reach' => ['views' => '0', 'replies' => null],
            'comments' => ['replies' => '15.5'],
            'bad profile' => ['views' => 15],
            0 => ['forwards' => 3],
        ]]], 'UTC');
        $this->app->instance(TelegramConfig::class, $config);

        $profiles = $config->analyticsScoreProfiles();
        $this->assertSame(0.0, $profiles['reach']['views']);
        $this->assertSame(2.0, $profiles['reach']['replies']);
        $this->assertSame(15.5, $profiles['comments']['replies']);
        $this->assertSame($profiles['balanced']['views'], $profiles['comments']['views']);
        $this->assertArrayNotHasKey('bad profile', $profiles);
        $this->assertArrayNotHasKey(0, $profiles);

        $rules = (new TelegramAnalyticsRequest)->rules()['scorePriority'];
        $this->assertTrue(Validator::make(['priority' => 'comments'], ['priority' => $rules])->passes());
        $this->assertFalse(Validator::make(['priority' => 'unknown'], ['priority' => $rules])->passes());
    }

    public function test_search_and_analytics_keep_their_bounds_when_configuration_is_partial(): void
    {
        $config = (new TelegramConfigFactory)->make([
            'analytics' => ['period_min_days' => 4, 'period_max_days' => 2, 'fetch' => null],
            'search' => ['messages_limit_default' => 900, 'messages_limit_max' => 700, 'comments_limit_max' => 4],
        ], ' ');

        $this->assertSame('UTC', $config->timezone());
        $this->assertSame([4], $config->analyticsPeriodDays());
        $this->assertSame(20, $config->analyticsFetchMaxPages());
        $this->assertSame(TelegramGatewayInterface::MAX_MESSAGES_PER_PAGE, $config->searchMessagesLimitDefault());
        $this->assertSame(4, $config->searchCommentsLimitDefault());
    }

    public function test_tracking_limits_match_keyword_validation_and_database_capacity(): void
    {
        $config = new TrackingConfig;
        $presenter = new TrackingPresenter($config);
        $request = new TelegramTrackingRequest;
        config(['telegram_tracking.keyword_min_length' => 4, 'telegram_tracking.keyword_max_length' => 8]);
        $this->assertSame(4, $presenter->limits()['keyword_min_length']);
        $this->assertSame(8, $presenter->limits()['keyword_max_length']);
        $rules = ['query' => $request->rules($config)['query']];
        $this->assertFalse(Validator::make(['query' => 'три'], $rules)->passes());
        $this->assertTrue(Validator::make(['query' => 'тест'], $rules)->passes());
        $this->assertTrue(Validator::make(['query' => str_repeat('🔍', 8)], $rules)->passes());
        $this->assertFalse(Validator::make(['query' => str_repeat('🔍', 9)], $rules)->passes());

        config(['telegram_tracking.keyword_max_length' => 200]);
        $this->assertSame(120, $presenter->limits()['keyword_max_length']);
        $rules = ['query' => $request->rules($config)['query']];
        $this->assertFalse(Validator::make(['query' => str_repeat('я', 121)], $rules)->passes());

        config(['telegram_tracking.keyword_max_length' => 2]);
        $this->assertSame(2, $presenter->limits()['keyword_min_length']);
        $this->assertSame(2, $presenter->limits()['keyword_max_length']);
        $request->merge(['mode' => 'user']);
        $rules = ['query' => $request->rules($config)['query']];
        $this->assertTrue(Validator::make(['query' => '123456789'], $rules)->passes());
    }
}
