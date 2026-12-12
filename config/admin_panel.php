<?php

declare(strict_types=1);

return [
    'dashboard' => [
        'default_period' => 7,
        'periods' => [7, 30, 90],
        'top_modules_limit' => 6,
        'slow_response_ms' => 1500,
        'queue_backlog_warning' => 25,
        'queue_paths' => [
            'osint.parser_runs.queue',
            'telegram_bot.queue',
            'telegram_tracking.queue',
            'telegram_analytics_reports.queue',
            'youtube_analytics_reports.queue',
            'bluesky_analytics_reports.queue',
            'mastodon_analytics_reports.queue',
            'site_intel_reports.queue',
            'news_media_reports.queue',
        ],
        'error_rate_warning_percent' => 2.0,
    ],
];
