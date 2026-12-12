<?php

namespace App\Modules\YouTube\Analytics\Reports;

use App\Models\YouTubeAnalyticsSchedule;
use App\Support\Reports\Scheduling\SocialReportConfig;

final class AnalyticsReportConfig extends SocialReportConfig
{
    public const MODULE = 'youtube';

    public const SCHEDULE = YouTubeAnalyticsSchedule::class;

    public static function error(string $reason): AnalyticsReportException
    {
        return new AnalyticsReportException($reason);
    }
}
