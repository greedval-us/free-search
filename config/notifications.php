<?php

$expiryTime = (string) env('SUBSCRIPTION_EXPIRY_NOTIFICATION_TIME', '09:00');

return [
    'subscription_expiry_time' => preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $expiryTime) ? $expiryTime : '09:00',
    'preview_limit' => max(1, min(50, (int) env('NOTIFICATION_PREVIEW_LIMIT', 8))),
    'history_hours' => [
        'welcome' => 24 * 30,
        'login_greeting' => 24,
        'login_ip' => 24 * max(1, (int) env('NOTIFICATION_LOGIN_IP_HISTORY_DAYS', 365)),
        'subscription_activated' => 24 * 30,
        'password_changed' => 1,
        'subscription_expiring' => 48,
    ],
];
