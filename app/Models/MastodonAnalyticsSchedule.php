<?php

namespace App\Models;

class MastodonAnalyticsSchedule extends SocialAnalyticsSchedule
{
    protected $table = 'mastodon_analytics_schedules';

    public static function targetsColumn(): string
    {
        return 'accounts';
    }

    public static function reportModel(): string
    {
        return MastodonAnalyticsReport::class;
    }
}
