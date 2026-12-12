<?php

use App\Modules\Telegram\Support\TelegramAnalyticsConfig;
use App\Modules\Telegram\Support\TelegramConfig;
use App\Modules\Telegram\Support\TelegramFraudConfig;
use App\Modules\Telegram\Support\TelegramScoreProfiles;
use App\Modules\Telegram\Support\TelegramSearchConfig;

$analyticsDefaults = TelegramAnalyticsConfig::DEFAULTS;
$fraudDefaults = TelegramFraudConfig::DEFAULTS;
$searchDefaults = TelegramSearchConfig::DEFAULTS;
$scoreProfiles = TelegramScoreProfiles::DEFAULTS;
foreach ($scoreProfiles as $profile => $weights) {
    foreach ($weights as $metric => $default) {
        $key = 'OSINT_TELEGRAM_ANALYTICS_SCORE_'.strtoupper($profile.'_'.$metric);
        $scoreProfiles[$profile][$metric] = (float) env($key, $default);
    }
}

return [
    'analytics' => [
        'period_min_days' => (int) env('OSINT_TELEGRAM_ANALYTICS_PERIOD_MIN_DAYS', $analyticsDefaults['period_min_days']),
        'period_max_days' => (int) env('OSINT_TELEGRAM_ANALYTICS_PERIOD_MAX_DAYS', $analyticsDefaults['period_max_days']),
        'custom_range_max_days' => (int) env('OSINT_TELEGRAM_ANALYTICS_CUSTOM_RANGE_MAX_DAYS', $analyticsDefaults['custom_range_max_days']),
        'summary_cache_ttl_seconds' => (int) env('OSINT_TELEGRAM_ANALYTICS_SUMMARY_CACHE_TTL', $analyticsDefaults['summary_cache_ttl_seconds']),
        'group_by_hour_threshold_hours' => (int) env('OSINT_TELEGRAM_ANALYTICS_GROUP_BY_HOUR_THRESHOLD_HOURS', $analyticsDefaults['group_by_hour_threshold_hours']),
        'top_posts_limit' => (int) env('OSINT_TELEGRAM_ANALYTICS_TOP_POSTS_LIMIT', $analyticsDefaults['top_posts_limit']),
        'top_distribution_limit' => (int) env('OSINT_TELEGRAM_ANALYTICS_TOP_DISTRIBUTION_LIMIT', $analyticsDefaults['top_distribution_limit']),
        'fetch' => [
            'max_pages' => (int) env('OSINT_TELEGRAM_ANALYTICS_FETCH_MAX_PAGES', $analyticsDefaults['fetch']['max_pages']),
            'page_limit' => (int) env('OSINT_TELEGRAM_ANALYTICS_FETCH_PAGE_LIMIT', $analyticsDefaults['fetch']['page_limit']),
        ],
        'audience' => [
            'top_authors_share_limit' => (int) env('OSINT_TELEGRAM_ANALYTICS_AUDIENCE_TOP_AUTHORS_SHARE_LIMIT', $analyticsDefaults['audience']['top_authors_share_limit']),
            'most_active_hours_limit' => (int) env('OSINT_TELEGRAM_ANALYTICS_AUDIENCE_MOST_ACTIVE_HOURS_LIMIT', $analyticsDefaults['audience']['most_active_hours_limit']),
            'hour_min' => (int) env('OSINT_TELEGRAM_ANALYTICS_AUDIENCE_HOUR_MIN', $analyticsDefaults['audience']['hour_min']),
            'hour_max' => (int) env('OSINT_TELEGRAM_ANALYTICS_AUDIENCE_HOUR_MAX', $analyticsDefaults['audience']['hour_max']),
        ],
        'fraud' => [
            'suspicious_post_excerpt_length' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_SUSPICIOUS_POST_EXCERPT_LENGTH', $fraudDefaults['suspicious_post_excerpt_length']),
            'suspicious_posts_limit' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_SUSPICIOUS_POSTS_LIMIT', $fraudDefaults['suspicious_posts_limit']),
            'risk_max_score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RISK_MAX_SCORE', $fraudDefaults['risk_max_score']),
            'risk_medium_threshold' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RISK_MEDIUM_THRESHOLD', $fraudDefaults['risk_medium_threshold']),
            'risk_high_threshold' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RISK_HIGH_THRESHOLD', $fraudDefaults['risk_high_threshold']),
            'post_rules' => [
                'interactions_without_views' => [
                    'interactions_min' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_INTERACTIONS_WITHOUT_VIEWS_INTERACTIONS_MIN', $fraudDefaults['post_rules']['interactions_without_views']['interactions_min']),
                    'score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_INTERACTIONS_WITHOUT_VIEWS_SCORE', $fraudDefaults['post_rules']['interactions_without_views']['score']),
                ],
                'high_reaction_ratio' => [
                    'reactions_min' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_HIGH_REACTION_RATIO_REACTIONS_MIN', $fraudDefaults['post_rules']['high_reaction_ratio']['reactions_min']),
                    'ratio_min' => (float) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_HIGH_REACTION_RATIO_RATIO_MIN', $fraudDefaults['post_rules']['high_reaction_ratio']['ratio_min']),
                    'score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_HIGH_REACTION_RATIO_SCORE', $fraudDefaults['post_rules']['high_reaction_ratio']['score']),
                ],
                'high_forward_ratio' => [
                    'forwards_min' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_HIGH_FORWARD_RATIO_FORWARDS_MIN', $fraudDefaults['post_rules']['high_forward_ratio']['forwards_min']),
                    'ratio_min' => (float) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_HIGH_FORWARD_RATIO_RATIO_MIN', $fraudDefaults['post_rules']['high_forward_ratio']['ratio_min']),
                    'score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_HIGH_FORWARD_RATIO_SCORE', $fraudDefaults['post_rules']['high_forward_ratio']['score']),
                ],
                'gifts_with_low_views' => [
                    'views_max_exclusive' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_GIFTS_WITH_LOW_VIEWS_VIEWS_MAX', $fraudDefaults['post_rules']['gifts_with_low_views']['views_max_exclusive']),
                    'score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_GIFTS_WITH_LOW_VIEWS_SCORE', $fraudDefaults['post_rules']['gifts_with_low_views']['score']),
                ],
                'high_interactions_low_views' => [
                    'interactions_min' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_HIGH_INTERACTIONS_LOW_VIEWS_INTERACTIONS_MIN', $fraudDefaults['post_rules']['high_interactions_low_views']['interactions_min']),
                    'views_max_exclusive' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_HIGH_INTERACTIONS_LOW_VIEWS_VIEWS_MAX', $fraudDefaults['post_rules']['high_interactions_low_views']['views_max_exclusive']),
                    'score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_HIGH_INTERACTIONS_LOW_VIEWS_SCORE', $fraudDefaults['post_rules']['high_interactions_low_views']['score']),
                ],
                'suspicious_post_min_risk_score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_RULE_SUSPICIOUS_POST_MIN_RISK_SCORE', $fraudDefaults['post_rules']['suspicious_post_min_risk_score']),
            ],
            'triggers' => [
                'zero_view_interactions' => [
                    'threshold' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_ZERO_VIEW_INTERACTIONS_THRESHOLD', $fraudDefaults['triggers']['zero_view_interactions']['threshold']),
                    'score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_ZERO_VIEW_INTERACTIONS_SCORE', $fraudDefaults['triggers']['zero_view_interactions']['score']),
                ],
                'author_concentration' => [
                    'messages_min' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_AUTHOR_CONCENTRATION_MESSAGES_MIN', $fraudDefaults['triggers']['author_concentration']['messages_min']),
                    'top_author_share_min' => (float) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_AUTHOR_CONCENTRATION_SHARE_MIN', $fraudDefaults['triggers']['author_concentration']['top_author_share_min']),
                    'score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_AUTHOR_CONCENTRATION_SCORE', $fraudDefaults['triggers']['author_concentration']['score']),
                ],
                'time_burst' => [
                    'messages_min' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_TIME_BURST_MESSAGES_MIN', $fraudDefaults['triggers']['time_burst']['messages_min']),
                    'burst_share_min' => (float) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_TIME_BURST_SHARE_MIN', $fraudDefaults['triggers']['time_burst']['burst_share_min']),
                    'score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_TIME_BURST_SCORE', $fraudDefaults['triggers']['time_burst']['score']),
                ],
                'reaction_ratio_cluster' => [
                    'views_min' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_REACTION_RATIO_CLUSTER_VIEWS_MIN', $fraudDefaults['triggers']['reaction_ratio_cluster']['views_min']),
                    'reactions_min' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_REACTION_RATIO_CLUSTER_REACTIONS_MIN', $fraudDefaults['triggers']['reaction_ratio_cluster']['reactions_min']),
                    'ratio_min' => (float) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_REACTION_RATIO_CLUSTER_RATIO_MIN', $fraudDefaults['triggers']['reaction_ratio_cluster']['ratio_min']),
                    'threshold' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_REACTION_RATIO_CLUSTER_THRESHOLD', $fraudDefaults['triggers']['reaction_ratio_cluster']['threshold']),
                    'score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_REACTION_RATIO_CLUSTER_SCORE', $fraudDefaults['triggers']['reaction_ratio_cluster']['score']),
                ],
                'suspicious_posts_cluster' => [
                    'threshold' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_SUSPICIOUS_POSTS_CLUSTER_THRESHOLD', $fraudDefaults['triggers']['suspicious_posts_cluster']['threshold']),
                    'score' => (int) env('OSINT_TELEGRAM_ANALYTICS_FRAUD_TRIGGER_SUSPICIOUS_POSTS_CLUSTER_SCORE', $fraudDefaults['triggers']['suspicious_posts_cluster']['score']),
                ],
            ],
        ],
        'score_profiles' => $scoreProfiles,
    ],
    'search' => [
        'messages_limit_default' => (int) env('OSINT_TELEGRAM_MESSAGES_LIMIT_DEFAULT', $searchDefaults['messages_limit_default']),
        'messages_limit_max' => (int) env('OSINT_TELEGRAM_MESSAGES_LIMIT_MAX', $searchDefaults['messages_limit_max']),
        'comments_limit_default' => (int) env('OSINT_TELEGRAM_COMMENTS_LIMIT_DEFAULT', $searchDefaults['comments_limit_default']),
        'comments_limit_max' => (int) env('OSINT_TELEGRAM_COMMENTS_LIMIT_MAX', $searchDefaults['comments_limit_max']),
    ],
    'parser' => [
        'custom_range_max_days' => (int) env('OSINT_TELEGRAM_PARSER_CUSTOM_RANGE_MAX_DAYS', TelegramConfig::DEFAULT_PARSER_RANGE_DAYS),
    ],
];
