<?php

use App\Support\Reports\Scheduling\SocialReportConfig;

return [
    ...SocialReportConfig::DEFAULTS,
    'timezone' => env('BLUESKY_ANALYTICS_REPORTS_TIMEZONE', 'Europe/Moscow'),
    'max_accounts' => 3,
    'fetch_max_pages' => (int) env('BLUESKY_ANALYTICS_REPORTS_FETCH_MAX_PAGES', 100),
    'queue' => [
        'connection' => env('BLUESKY_ANALYTICS_REPORTS_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database')),
        'name' => env('BLUESKY_ANALYTICS_REPORTS_QUEUE', 'bluesky-analytics-reports'),
        'timeout' => SocialReportConfig::DEFAULT_QUEUE_TIMEOUT,
    ],
];
