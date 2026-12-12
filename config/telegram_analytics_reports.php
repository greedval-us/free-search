<?php

use App\Support\Reports\Scheduling\SocialReportConfig;

return [
    ...SocialReportConfig::DEFAULTS,
    'timezone' => env('TELEGRAM_ANALYTICS_REPORTS_TIMEZONE', 'Europe/Moscow'),
    'max_groups' => 3,
    'queue' => [
        'connection' => env('TELEGRAM_ANALYTICS_REPORTS_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database')),
        'name' => env('TELEGRAM_ANALYTICS_REPORTS_QUEUE', 'telegram-analytics-reports'),
        'timeout' => SocialReportConfig::DEFAULT_QUEUE_TIMEOUT,
    ],
];
