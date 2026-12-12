<?php

namespace App\Modules\YouTube\Analytics\Reports;

use App\Models\YouTubeAnalyticsSchedule;
use App\Support\Reports\Scheduling\SocialReportConfig;

final class AnalyticsReportConfig extends SocialReportConfig
{
    public static function moduleKey(): string
    {
        return 'youtube';
    }

    public static function scheduleModel(): string
    {
        return YouTubeAnalyticsSchedule::class;
    }

    public static function error(string $reason): AnalyticsReportException
    {
        return new AnalyticsReportException($reason);
    }
}
