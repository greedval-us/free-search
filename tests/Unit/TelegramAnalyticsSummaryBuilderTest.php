<?php

namespace Tests\Unit;

use App\Modules\Telegram\Analytics\TelegramAnalyticsAudienceCalculator;
use App\Modules\Telegram\Analytics\TelegramAnalyticsFraudCalculator;
use App\Modules\Telegram\Analytics\TelegramAnalyticsFunnelCalculator;
use App\Modules\Telegram\Analytics\TelegramAnalyticsOpinionLeadersBuilder;
use App\Modules\Telegram\Analytics\TelegramAnalyticsPostMetricsBuilder;
use App\Modules\Telegram\Analytics\TelegramAnalyticsSummaryBuilder;
use App\Modules\Telegram\Analytics\TelegramAnalyticsTopPosts;
use App\Modules\Telegram\Support\TelegramConfigFactory;
use PHPUnit\Framework\TestCase;

final class TelegramAnalyticsSummaryBuilderTest extends TestCase
{
    private const WEIGHTS = ['views' => 0.001, 'forwards' => 1.0, 'reactions' => 0.0, 'replies' => 0.0, 'gifts' => 0.0];

    public function test_bounded_ranking_matches_a_stable_sort_after_rounding(): void
    {
        $metrics = new TelegramAnalyticsPostMetricsBuilder;
        $ranking = new TelegramAnalyticsTopPosts(7, $metrics);
        $expected = [];
        foreach (range(1, 1000) as $index) {
            $item = ['id' => 1001 - $index, 'views' => $index % 5, 'forwards' => $index % 23];
            $values = $metrics->extractMessageMetrics($item);
            $ranking->add($item, $values, self::WEIGHTS);
            $expected[] = $metrics->buildTopPostRow($item, $values, $item['views'] * 0.001 + $item['forwards']);
        }
        usort($expected, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $this->assertSame(array_slice($expected, 0, 7), $ranking->rows());
        $this->assertCount(7, $ranking->rows());
    }

    public function test_ranking_does_not_limit_totals_distributions_timeline_or_funnel(): void
    {
        $config = (new TelegramConfigFactory)->make(['analytics' => ['top_posts_limit' => 1, 'top_distribution_limit' => 1]], 'UTC');
        $builder = new TelegramAnalyticsSummaryBuilder(
            new TelegramAnalyticsFunnelCalculator,
            new TelegramAnalyticsAudienceCalculator($config),
            new TelegramAnalyticsOpinionLeadersBuilder($config),
            new TelegramAnalyticsFraudCalculator($config),
            new TelegramAnalyticsPostMetricsBuilder,
            $config,
        );
        $timeline = ['1970-01-01 03:00' => array_fill_keys(
            ['messages', 'views', 'forwards', 'replies', 'reactions', 'gifts', 'media', 'interactions'], 0
        )];
        $summary = $builder->build([
            ['id' => 2, 'date' => 10, 'views' => 3, 'authorId' => 1, 'reactions' => [['emoji' => 'A', 'count' => 3]]],
            ['id' => 1, 'date' => 20, 'views' => 4, 'authorId' => 2, 'reactions' => [['emoji' => 'B', 'count' => 1]], 'media' => ['type' => 'photo']],
        ], $timeline, 'channel', self::WEIGHTS, 'hour', 'Europe/Moscow');

        $this->assertSame([2], array_column($summary['topPosts'], 'id'));
        $this->assertSame(2, $summary['totals']['uniqueAuthors']);
        $this->assertSame(3.5, $summary['totals']['avgViewsPerPost']);
        $this->assertSame(2.0, $summary['totals']['avgInteractionsPerPost']);
        $this->assertSame(2, $summary['timeline'][0]['messages']);
        $this->assertSame(4, $summary['timeline'][0]['interactions']);
        $this->assertSame(2, $summary['funnel']['stages'][0]['value']);
        $this->assertSame('photo', $summary['topMedia'][0]['key']);
        $this->assertSame([75.0], array_column($summary['topReactions'], 'share'));

        $empty = $builder->build([], [], 'channel', self::WEIGHTS, 'day');
        $this->assertSame([], $empty['topPosts']);
        $this->assertSame(0.0, $empty['totals']['avgViewsPerPost']);
    }
}
