<?php

namespace App\Models;

class TelegramAnalyticsSchedule extends SocialAnalyticsSchedule
{
    protected $table = 'telegram_analytics_schedules';

    public static function targetsColumn(): string
    {
        return 'groups';
    }

    public static function reportModel(): string
    {
        return TelegramAnalyticsReport::class;
    }
}
