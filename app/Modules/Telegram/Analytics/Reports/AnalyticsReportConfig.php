<?php

namespace App\Modules\Telegram\Analytics\Reports;

use App\Models\TelegramAnalyticsSchedule;
use App\Support\Reports\Scheduling\SocialReportConfig;

final class AnalyticsReportConfig extends SocialReportConfig
{
    public static function moduleKey(): string
    {
        return 'telegram';
    }

    public static function scheduleModel(): string
    {
        return TelegramAnalyticsSchedule::class;
    }

    public static function error(string $reason): AnalyticsReportException
    {
        return new AnalyticsReportException($reason);
    }
}
