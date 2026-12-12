<?php

namespace App\Modules\Bluesky\Analytics\Reports;

use App\Models\BlueskyAnalyticsSchedule;
use App\Support\Reports\Scheduling\SocialReportConfig;

final class AnalyticsReportConfig extends SocialReportConfig
{
    public static function moduleKey(): string
    {
        return 'bluesky';
    }

    public static function scheduleModel(): string
    {
        return BlueskyAnalyticsSchedule::class;
    }

    public static function error(string $reason): AnalyticsReportException
    {
        return new AnalyticsReportException($reason);
    }

    public function maxAccounts(): int
    {
        return $this->integer('max_accounts');
    }
}
