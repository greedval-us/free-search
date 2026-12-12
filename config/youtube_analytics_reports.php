<?php

use App\Support\Reports\Scheduling\SocialReportConfig;

return [
    ...SocialReportConfig::DEFAULTS,
    'timezone' => env('YOUTUBE_ANALYTICS_REPORTS_TIMEZONE', 'Europe/Moscow'),
    'max_channels' => 3,
    'fetch_max_pages' => (int) env('YOUTUBE_ANALYTICS_REPORTS_FETCH_MAX_PAGES', 100),
    'queue' => [
        'connection' => env('YOUTUBE_ANALYTICS_REPORTS_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database')),
        'name' => env('YOUTUBE_ANALYTICS_REPORTS_QUEUE', 'youtube-analytics-reports'),
        'timeout' => SocialReportConfig::DEFAULT_QUEUE_TIMEOUT,
    ],
];
