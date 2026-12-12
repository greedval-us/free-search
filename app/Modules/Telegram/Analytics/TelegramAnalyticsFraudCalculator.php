<?php

namespace App\Modules\Telegram\Analytics;

use App\Modules\Telegram\Support\TelegramConfig;

class TelegramAnalyticsFraudCalculator
{
    public function __construct(private readonly TelegramConfig $config) {}

    /**
     * @param array<int, array{
     *     id?: int,
     *     date?: int,
     *     message?: string,
     *     telegramUrl?: string|null,
     *     views?: int,
     *     forwards?: int,
     *     replies?: int,
     *     reactions?: int,
     *     gifts?: int,
     *     interactions?: int
     * }> $posts
     * @param  array<int, array<string, mixed>>  $timeline
     * @param  array<string, mixed>  $totals
     * @param  array<string, mixed>  $audience
     * @return array<string, mixed>
     */
    public function build(array $posts, array $timeline, array $totals, array $audience): array
    {
        $postRisk = new TelegramAnalyticsPostRiskCalculator($this->config);
        $rules = $this->config->analyticsFraudTriggerRules();
        $ratioRule = $rules['reaction_ratio_cluster'];
        $suspiciousPosts = [];
        $zeroViewWithInteractions = 0;
        $highRatioReactions = 0;

        foreach ($posts as $post) {
            $suspicious = $postRisk->suspiciousPost($post);
            if ($suspicious !== null) {
                $suspiciousPosts[] = $suspicious;
            }

            $views = (int) ($post['views'] ?? 0);
            $reactions = (int) ($post['reactions'] ?? 0);
            if ($views === 0 && (int) ($post['interactions'] ?? 0) > 0) {
                $zeroViewWithInteractions++;
            }
            if ($views >= $ratioRule['views_min'] && $reactions >= $ratioRule['reactions_min']
                && $reactions / max(1, $views) >= $ratioRule['ratio_min']) {
                $highRatioReactions++;
            }
        }

        usort($suspiciousPosts, static fn (array $left, array $right): int => $right['riskScore'] <=> $left['riskScore']);

        $messages = max(1, (int) ($totals['messages'] ?? 0));
        $maxBucketMessages = 0;
        foreach ($timeline as $bucket) {
            $maxBucketMessages = max($maxBucketMessages, (int) ($bucket['messages'] ?? 0));
        }

        $triggers = $this->triggers($rules, $messages, [
            'zero_view_interactions' => $zeroViewWithInteractions,
            'author_concentration' => (float) ($audience['topAuthorShare'] ?? 0.0),
            'time_burst' => round(($maxBucketMessages / $messages) * 100, 1),
            'reaction_ratio_cluster' => $highRatioReactions,
            'suspicious_posts_cluster' => count($suspiciousPosts),
        ]);
        $riskScore = min($this->config->analyticsFraudRiskMaxScore(), array_sum(array_column($triggers, 'score')));

        return [
            'riskLevel' => match (true) {
                $riskScore >= $this->config->analyticsFraudRiskHighThreshold() => 'high',
                $riskScore >= $this->config->analyticsFraudRiskMediumThreshold() => 'medium',
                default => 'low',
            },
            'riskScore' => $riskScore,
            'triggers' => $triggers,
            'suspiciousPosts' => array_slice($suspiciousPosts, 0, $this->config->analyticsFraudSuspiciousPostsLimit()),
            'suspiciousPostsCount' => count($suspiciousPosts),
        ];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<string, int|float>  $values
     * @return list<array{key: string, score: int, value: int|float, threshold: int|float}>
     */
    private function triggers(array $rules, int $messages, array $values): array
    {
        $triggers = [];
        foreach ($values as $key => $value) {
            $rule = $rules[$key];
            $threshold = match ($key) {
                'author_concentration' => $rule['top_author_share_min'],
                'time_burst' => $rule['burst_share_min'],
                default => $rule['threshold'],
            };

            if ($value < $threshold || (isset($rule['messages_min']) && $messages < $rule['messages_min'])) {
                continue;
            }

            $triggers[] = ['key' => $key, 'score' => $rule['score'], 'value' => $value, 'threshold' => $threshold];
        }

        return $triggers;
    }
}
