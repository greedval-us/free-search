<?php

namespace App\Models;

class TelegramAnalyticsSchedule extends SocialAnalyticsSchedule
{
    public const TARGETS = 'groups';

    public const REPORT = TelegramAnalyticsReport::class;

    protected $table = 'telegram_analytics_schedules';
}
