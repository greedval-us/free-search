<?php

namespace App\Models;

class YouTubeAnalyticsSchedule extends SocialAnalyticsSchedule
{
    protected $table = 'youtube_analytics_schedules';

    public static function targetsColumn(): string
    {
        return 'channels';
    }

    public static function reportModel(): string
    {
        return YouTubeAnalyticsReport::class;
    }
}
