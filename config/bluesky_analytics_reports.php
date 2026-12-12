<?php

use App\Support\Reports\Scheduling\SocialReportConfig;

return [
    ...SocialReportConfig::DEFAULTS,
    'timezone' => env('BLUESKY_ANALYTICS_REPORTS_TIMEZONE', 'Europe/Moscow'),
    'max_accounts' => 3,
    'fetch_max_pages' => (int) env('BLUESKY_ANALYTICS_REPORTS_FETCH_MAX_PAGES', 100),
    'http' => [
        'timeout_seconds' => (int) env('BLUESKY_ANALYTICS_REPORTS_HTTP_TIMEOUT', 20),
        'connect_timeout_seconds' => (int) env('BLUESKY_ANALYTICS_REPORTS_CONNECT_TIMEOUT', 5),
        'attempts' => (int) env('BLUESKY_ANALYTICS_REPORTS_HTTP_ATTEMPTS', 2),
        'retry_delay_milliseconds' => (int) env('BLUESKY_ANALYTICS_REPORTS_RETRY_DELAY_MS', 250),
        'completion_reserve_seconds' => 5,
    ],
    'queue' => [
        'connection' => env('BLUESKY_ANALYTICS_REPORTS_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database')),
        'name' => env('BLUESKY_ANALYTICS_REPORTS_QUEUE', 'bluesky-analytics-reports'),
        'timeout' => SocialReportConfig::DEFAULT_QUEUE_TIMEOUT,
    ],
];
