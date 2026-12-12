<?php

namespace App\Modules\Telegram\Analytics\Reports;

use App\Models\TelegramAnalyticsSchedule;
use App\Support\Reports\Scheduling\SocialReportConfig;

final class AnalyticsReportConfig extends SocialReportConfig
{
    public const MODULE = 'telegram';

    public const SCHEDULE = TelegramAnalyticsSchedule::class;

    public static function error(string $reason): AnalyticsReportException
    {
        return new AnalyticsReportException($reason);
    }
}
