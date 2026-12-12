<?php

namespace App\Modules\Telegram\Analytics;

use App\Modules\Telegram\Support\TelegramConfig;
use Illuminate\Support\Str;

final readonly class TelegramAnalyticsPostRiskCalculator
{
    public function __construct(private TelegramConfig $config) {}

    /**
     * @param  array<string, mixed>  $post
     * @return array{id: int, date: int, message: string, telegramUrl: string|null, riskScore: int, reasons: list<string>}|null
     */
    public function suspiciousPost(array $post): ?array
    {
        $rules = $this->config->analyticsFraudPostRules();
        $views = (int) ($post['views'] ?? 0);
        $forwards = (int) ($post['forwards'] ?? 0);
        $reactions = (int) ($post['reactions'] ?? 0);
        $interactions = (int) ($post['interactions'] ?? 0);
        $gifts = (int) ($post['gifts'] ?? 0);

        $matches = [
            'interactions_without_views' => $views === 0
                && $interactions >= $rules['interactions_without_views']['interactions_min'],
            'high_reaction_ratio' => $views > 0
                && $reactions >= $rules['high_reaction_ratio']['reactions_min']
                && $reactions / $views >= $rules['high_reaction_ratio']['ratio_min'],
            'high_forward_ratio' => $views > 0
                && $forwards >= $rules['high_forward_ratio']['forwards_min']
                && $forwards / $views >= $rules['high_forward_ratio']['ratio_min'],
            'gifts_with_low_views' => $gifts > 0 && $views < $rules['gifts_with_low_views']['views_max_exclusive'],
            'high_interactions_low_views' => $interactions >= $rules['high_interactions_low_views']['interactions_min']
                && $views < $rules['high_interactions_low_views']['views_max_exclusive'],
        ];

        $score = 0;
        $reasons = [];
        foreach ($matches as $key => $matched) {
            if ($matched) {
                $score += $rules[$key]['score'];
                $reasons[] = $key;
            }
        }

        if ($score < $rules['suspicious_post_min_risk_score']) {
            return null;
        }

        return [
            'id' => (int) ($post['id'] ?? 0),
            'date' => (int) ($post['date'] ?? 0),
            'message' => Str::limit(trim((string) ($post['message'] ?? '')), $this->config->analyticsFraudSuspiciousPostExcerptLength()),
            'telegramUrl' => $post['telegramUrl'] ?? null,
            'riskScore' => $score,
            'reasons' => $reasons,
        ];
    }
}
