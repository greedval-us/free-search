<?php

return [
    'default' => [
        'attempts' => (int) env('OSINT_FRONTEND_RETRY_DEFAULT_ATTEMPTS', 2),
        'base_delay_ms' => (int) env('OSINT_FRONTEND_RETRY_DEFAULT_BASE_DELAY_MS', 250),
        'max_delay_ms' => (int) env('OSINT_FRONTEND_RETRY_DEFAULT_MAX_DELAY_MS', 1500),
        'retry_on_network_error' => (bool) env('OSINT_FRONTEND_RETRY_DEFAULT_ON_NETWORK_ERROR', true),
        'retry_on_statuses' => [408, 425, 429, 500, 502, 503, 504],
    ],
    'endpoint_rules' => [
        [
            'path' => '/telegram/parser/status/',
            'methods' => ['GET'],
            'policy' => [
                'attempts' => (int) env('OSINT_FRONTEND_RETRY_PARSER_STATUS_ATTEMPTS', 4),
                'base_delay_ms' => (int) env('OSINT_FRONTEND_RETRY_PARSER_STATUS_BASE_DELAY_MS', 120),
                'max_delay_ms' => (int) env('OSINT_FRONTEND_RETRY_PARSER_STATUS_MAX_DELAY_MS', 1200),
            ],
        ],
        [
            'path' => '/site-intel/site-health',
            'methods' => ['GET'],
            'policy' => [
                'attempts' => (int) env('OSINT_FRONTEND_RETRY_SITE_HEALTH_ATTEMPTS', 2),
                'base_delay_ms' => (int) env('OSINT_FRONTEND_RETRY_SITE_HEALTH_BASE_DELAY_MS', 220),
                'max_delay_ms' => (int) env('OSINT_FRONTEND_RETRY_SITE_HEALTH_MAX_DELAY_MS', 1000),
            ],
        ],
        [
            'path' => '/site-intel/domain-lite',
            'methods' => ['GET'],
            'policy' => [
                'attempts' => (int) env('OSINT_FRONTEND_RETRY_DOMAIN_LITE_ATTEMPTS', 2),
                'base_delay_ms' => (int) env('OSINT_FRONTEND_RETRY_DOMAIN_LITE_BASE_DELAY_MS', 200),
                'max_delay_ms' => (int) env('OSINT_FRONTEND_RETRY_DOMAIN_LITE_MAX_DELAY_MS', 1000),
            ],
        ],
    ],
];
