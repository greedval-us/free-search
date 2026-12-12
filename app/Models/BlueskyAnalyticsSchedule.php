<?php

namespace App\Models;

class BlueskyAnalyticsSchedule extends SocialAnalyticsSchedule
{
    protected $table = 'bluesky_analytics_schedules';

    public static function targetsColumn(): string
    {
        return 'accounts';
    }

    public static function reportModel(): string
    {
        return BlueskyAnalyticsReport::class;
    }
}
