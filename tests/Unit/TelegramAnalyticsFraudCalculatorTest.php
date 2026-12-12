<?php

namespace Tests\Unit;

use App\Modules\Telegram\Analytics\TelegramAnalyticsFraudCalculator;
use App\Modules\Telegram\Support\TelegramConfigFactory;
use PHPUnit\Framework\TestCase;

final class TelegramAnalyticsFraudCalculatorTest extends TestCase
{
    public function test_partial_rules_are_normalized_before_calculation_and_missing_values_keep_defaults(): void
    {
        $factory = new TelegramConfigFactory;
        $defaults = $factory->make([], 'UTC');
        $config = $factory->make(['analytics' => ['fraud' => [
            'post_rules' => ['high_forward_ratio' => ['ratio_min' => '0.9', 'score' => null]],
            'triggers' => ['time_burst' => null, 'zero_view_interactions' => ['threshold' => '1']],
        ]]], 'UTC');

        $this->assertSame(0.9, $config->analyticsFraudPostRules()['high_forward_ratio']['ratio_min']);
        $this->assertSame($defaults->analyticsFraudPostRules()['high_forward_ratio']['score'], $config->analyticsFraudPostRules()['high_forward_ratio']['score']);
        $this->assertSame($defaults->analyticsFraudTriggerRules()['time_burst'], $config->analyticsFraudTriggerRules()['time_burst']);
        $this->assertSame(1, $config->analyticsFraudTriggerRules()['zero_view_interactions']['threshold']);
        $this->assertSame(0, (new TelegramAnalyticsFraudCalculator($config))->build([], [], [], [])['riskScore']);
    }

    public function test_aggregate_rules_count_all_posts_before_limiting_the_displayed_list(): void
    {
        $config = (new TelegramConfigFactory)->make(['analytics' => ['fraud' => [
            'suspicious_posts_limit' => 1,
        ]]], 'UTC');
        $posts = [
            ...array_fill(0, 3, ['views' => 0, 'interactions' => 5]),
            ...array_fill(0, 3, ['views' => 20, 'reactions' => 10]),
            ['id' => 77, 'views' => 20, 'reactions' => 20, 'forwards' => 15, 'interactions' => 50],
        ];
        $result = (new TelegramAnalyticsFraudCalculator($config))->build(
            $posts, [['messages' => 9]], ['messages' => 20], ['topAuthorShare' => 60]
        );

        $this->assertSame('high', $result['riskLevel']);
        $this->assertSame(100, $result['riskScore']);
        $this->assertSame(['zero_view_interactions', 'author_concentration', 'time_burst', 'reaction_ratio_cluster', 'suspicious_posts_cluster'], array_column($result['triggers'], 'key'));
        $this->assertSame([3, 60.0, 45.0, 4, 4], array_column($result['triggers'], 'value'));
        $this->assertSame(4, $result['suspiciousPostsCount']);
        $this->assertCount(1, $result['suspiciousPosts']);
        $this->assertSame(77, $result['suspiciousPosts'][0]['id']);
        $this->assertSame(65, $result['suspiciousPosts'][0]['riskScore']);
        $this->assertSame(['high_reaction_ratio', 'high_forward_ratio', 'high_interactions_low_views'], $result['suspiciousPosts'][0]['reasons']);
    }

    public function test_partial_rules_override_only_configured_values_including_zero(): void
    {
        $config = (new TelegramConfigFactory)->make(['analytics' => ['fraud' => [
            'post_rules' => [
                'interactions_without_views' => ['score' => 0],
                'gifts_with_low_views' => ['score' => 31],
            ],
            'triggers' => ['suspicious_posts_cluster' => ['threshold' => 1, 'score' => 43]],
        ]]], 'UTC');
        $result = (new TelegramAnalyticsFraudCalculator($config))->build([
            ['views' => 0, 'interactions' => 5],
            ['views' => 9, 'gifts' => 1],
            ['views' => 10, 'gifts' => 1],
        ], [], [], []);
        $this->assertSame('medium', $result['riskLevel']);
        $this->assertSame(43, $result['riskScore']);
        $this->assertSame(1, $result['suspiciousPostsCount']);
        $this->assertSame(31, $result['suspiciousPosts'][0]['riskScore']);
        $this->assertSame(['gifts_with_low_views'], $result['suspiciousPosts'][0]['reasons']);
    }
}
