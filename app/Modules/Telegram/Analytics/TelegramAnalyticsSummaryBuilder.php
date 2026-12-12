<?php

namespace App\Modules\Telegram\Analytics;

use App\Modules\Telegram\Support\TelegramConfig;

class TelegramAnalyticsSummaryBuilder
{
    public function __construct(
        private readonly TelegramAnalyticsFunnelCalculator $funnelCalculator,
        private readonly TelegramAnalyticsAudienceCalculator $audienceCalculator,
        private readonly TelegramAnalyticsOpinionLeadersBuilder $opinionLeadersBuilder,
        private readonly TelegramAnalyticsFraudCalculator $fraudCalculator,
        private readonly TelegramAnalyticsPostMetricsBuilder $postMetricsBuilder,
        private readonly TelegramConfig $config,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, array<string, mixed>>  $timeline
     * @param  array{views: float, forwards: float, replies: float, reactions: float, gifts: float}  $weights
     * @return array<string, mixed>
     */
    public function build(
        array $items,
        array $timeline,
        string $chatUsername,
        array $weights,
        string $groupBy,
        ?string $timezone = null
    ): array {
        $timezone ??= $this->config->timezone();
        $aggregate = new TelegramAnalyticsAggregate($timeline, $groupBy, $timezone, $this->config->analyticsTopDistributionLimit());
        $topPosts = new TelegramAnalyticsTopPosts($this->config->analyticsTopPostsLimit(), $this->postMetricsBuilder);
        $authorStats = [];
        $authorDailyStats = [];
        $hourlyActivity = array_fill(0, 24, 0);
        $posts = [];

        foreach ($items as $item) {
            $messageMetrics = $this->postMetricsBuilder->extractMessageMetrics($item);
            $timestamp = $messageMetrics['date'];

            $this->audienceCalculator->accumulateHourActivity($hourlyActivity, $timestamp, $timezone);
            $aggregate->add($item, $messageMetrics);
            $topPosts->add($item, $messageMetrics, $weights);

            $authorContext = $this->opinionLeadersBuilder->resolveContext($item);
            $this->opinionLeadersBuilder->accumulate(
                $authorStats,
                $authorDailyStats,
                $authorContext,
                $timestamp,
                $messageMetrics['forwards'],
                $messageMetrics['replies'],
                $messageMetrics['reactions'],
                $messageMetrics['gifts'],
                $weights,
                $timezone
            );

            // Both calculators read the same full sample, independently of the ranking limit.
            $posts[] = [
                'id' => (int) ($item['id'] ?? 0),
                'date' => $messageMetrics['date'],
                'message' => trim((string) ($item['message'] ?? '')),
                'telegramUrl' => $item['telegramUrl'] ?? null,
                'views' => $messageMetrics['views'],
                'forwards' => $messageMetrics['forwards'],
                'replies' => $messageMetrics['replies'],
                'reactions' => $messageMetrics['reactions'],
                'gifts' => $messageMetrics['gifts'],
                'interactions' => $messageMetrics['interactions'],
            ];
        }

        $totals = $aggregate->totals(count($authorStats));
        $timelineValues = $aggregate->timeline();
        $opinionLeaders = $this->opinionLeadersBuilder->buildLeaders($authorStats);
        $opinionLeaderKeys = array_map(
            static fn (array $leader): string => (string) ($leader['authorKey'] ?? ''),
            $opinionLeaders
        );

        $funnel = $this->funnelCalculator->build($posts);
        $audience = $this->audienceCalculator->build($authorStats, (int) $totals['messages'], $hourlyActivity);
        $fraudSignals = $this->fraudCalculator->build($posts, $timelineValues, $totals, $audience);

        return [
            'totals' => $totals,
            'funnel' => $funnel,
            'audience' => $audience,
            'fraudSignals' => $fraudSignals,
            'timeline' => $timelineValues,
            'topMedia' => $aggregate->topMedia(),
            'topReactions' => $aggregate->topReactions(),
            'topPosts' => $topPosts->rows(),
            'opinionLeaders' => $opinionLeaders,
            'opinionLeadersDaily' => $this->opinionLeadersBuilder->buildLeadersDaily($authorDailyStats, $opinionLeaderKeys),
            'chatUsername' => $chatUsername,
        ];
    }
}
