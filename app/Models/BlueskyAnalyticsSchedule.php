<?php

namespace App\Models;

class BlueskyAnalyticsSchedule extends SocialAnalyticsSchedule
{
    public const TARGETS = 'accounts';

    public const REPORT = BlueskyAnalyticsReport::class;

    protected $table = 'bluesky_analytics_schedules';
}
