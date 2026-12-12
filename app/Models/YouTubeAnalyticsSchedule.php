<?php

namespace App\Models;

class YouTubeAnalyticsSchedule extends SocialAnalyticsSchedule
{
    public const TARGETS = 'channels';

    public const REPORT = YouTubeAnalyticsReport::class;

    protected $table = 'youtube_analytics_schedules';
}
