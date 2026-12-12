<?php

namespace App\Models;

class MastodonAnalyticsSchedule extends SocialAnalyticsSchedule
{
    public const TARGETS = 'accounts';

    public const REPORT = MastodonAnalyticsReport::class;

    protected $table = 'mastodon_analytics_schedules';
}
