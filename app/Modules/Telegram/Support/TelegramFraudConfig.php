<?php

namespace App\Modules\Telegram\Support;

final readonly class TelegramFraudConfig
{
    public const DEFAULTS = [
        'suspicious_post_excerpt_length' => 160,
        'suspicious_posts_limit' => 5,
        'risk_max_score' => 100,
        'risk_medium_threshold' => 30,
        'risk_high_threshold' => 60,
        'post_rules' => [
            'interactions_without_views' => [
                'interactions_min' => 5,
                'score' => 35,
            ],
            'high_reaction_ratio' => [
                'reactions_min' => 20,
                'ratio_min' => 0.7,
                'score' => 30,
            ],
            'high_forward_ratio' => [
                'forwards_min' => 15,
                'ratio_min' => 0.5,
                'score' => 25,
            ],
            'gifts_with_low_views' => [
                'views_max_exclusive' => 10,
                'score' => 20,
            ],
            'high_interactions_low_views' => [
                'interactions_min' => 50,
                'views_max_exclusive' => 30,
                'score' => 10,
            ],
            'suspicious_post_min_risk_score' => 30,
        ],
        'triggers' => [
            'zero_view_interactions' => [
                'threshold' => 3,
                'score' => 30,
            ],
            'author_concentration' => [
                'messages_min' => 20,
                'top_author_share_min' => 60.0,
                'score' => 20,
            ],
            'time_burst' => [
                'messages_min' => 20,
                'burst_share_min' => 45.0,
                'score' => 20,
            ],
            'reaction_ratio_cluster' => [
                'views_min' => 20,
                'reactions_min' => 10,
                'ratio_min' => 0.5,
                'threshold' => 3,
                'score' => 15,
            ],
            'suspicious_posts_cluster' => [
                'threshold' => 3,
                'score' => 15,
            ],
        ],
    ];

    /** @var array<string, mixed> */
    public array $postRules;

    /** @var array<string, mixed> */
    public array $triggerRules;

    public int $suspiciousPostExcerptLength;

    public int $suspiciousPostsLimit;

    public int $riskMaxScore;

    public int $riskMediumThreshold;

    public int $riskHighThreshold;

    /** @param array<string, mixed> $settings */
    public function __construct(array $settings)
    {
        $this->postRules = $settings['post_rules'];
        $this->triggerRules = $settings['triggers'];
        $this->suspiciousPostExcerptLength = max(1, $settings['suspicious_post_excerpt_length']);
        $this->suspiciousPostsLimit = max(1, $settings['suspicious_posts_limit']);
        $this->riskMaxScore = max(1, $settings['risk_max_score']);
        $this->riskMediumThreshold = max(0, $settings['risk_medium_threshold']);
        $this->riskHighThreshold = max($this->riskMediumThreshold, $settings['risk_high_threshold']);
    }
}
