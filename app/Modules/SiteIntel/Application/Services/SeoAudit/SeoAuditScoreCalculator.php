<?php

namespace App\Modules\SiteIntel\Application\Services\SeoAudit;

use App\Modules\SiteIntel\Enums\SiteIntelScoreLevel;

final class SeoAuditScoreCalculator
{
    private const SCORE_MIN = 0;

    private const SCORE_MAX = 100;

    private const SIGNAL_PENALTIES = [
        'title_length_out_of_range' => 10,
        'description_length_out_of_range' => 8,
        'invalid_h1_count' => 10,
        'not_indexable' => 20,
        'robots_missing' => 8,
        'sitemap_missing' => 8,
        'slow_response' => 8,
        'heavy_page' => 6,
        'https_missing' => 15,
        'mixed_content' => 7,
        'missing_mobile_viewport' => 8,
        'soft_404_detected' => 15,
        'render_blocking_resources' => 5,
        'pagination_signals_incomplete' => 3,
        'empty_anchor_links' => 4,
        'images_missing_alt' => 5,
        'thin_content_detected' => 5,
        'low_text_to_html_ratio' => 4,
        'low_internal_linking' => 4,
        'html_structure_issues' => 3,
        'hreflang_missing_reciprocal' => 4,
        'hreflang_missing_x_default' => 2,
        'crawl_budget_no_bot_hits' => 3,
        'crawl_budget_bot_5xx' => 5,
        'duplicate_titles' => 5,
        'missing_canonical' => 5,
        'hreflang_conflicts' => 4,
        'sitemap_non_200_urls' => 6,
    ];

    private const PROFILE_WEIGHTS = [
        'title_length_out_of_range' => 'meta',
        'slow_response' => 'performance',
        'heavy_page' => 'page_size',
        'render_blocking_resources' => 'render_blocking',
        'low_text_to_html_ratio' => 'text_ratio',
        'crawl_budget_no_bot_hits' => 'crawl_budget_hits',
        'crawl_budget_bot_5xx' => 'crawl_budget_5xx',
    ];

    public function __construct(private readonly SeoAuditScoringProfilePolicy $profilePolicy) {}

    /** @param list<string> $findings */
    public function calculate(array $findings, string $profileKey): array
    {
        $score = self::SCORE_MAX;
        $signals = [];
        $weights = $this->profilePolicy->weights($profileKey);

        foreach ($findings as $signal) {
            // A finding can carry a recommendation without affecting the score.
            if (! isset(self::SIGNAL_PENALTIES[$signal])) {
                continue;
            }

            $weight = self::PROFILE_WEIGHTS[$signal] ?? null;
            $score -= (int) round(self::SIGNAL_PENALTIES[$signal] * ($weight === null ? 1.0 : $weights[$weight]));
            $signals[] = $signal;
        }

        $score += $this->profilePolicy->baseBonus($profileKey);
        $score = max(self::SCORE_MIN, min(self::SCORE_MAX, $score));
        $levelThresholds = $this->profilePolicy->levelThresholds($profileKey);
        $level = SiteIntelScoreLevel::fromThresholds(
            $score,
            $levelThresholds['high'],
            $levelThresholds['medium'],
        )->value;

        return [
            'value' => $score,
            'level' => $level,
            'profile' => $profileKey,
            'signals' => $signals,
        ];
    }
}
