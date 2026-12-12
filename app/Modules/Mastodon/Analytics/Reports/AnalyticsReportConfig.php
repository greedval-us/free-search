<?php

namespace App\Modules\Mastodon\Analytics\Reports;

use App\Models\MastodonAnalyticsSchedule;
use App\Support\Reports\Scheduling\SocialReportConfig;

final class AnalyticsReportConfig extends SocialReportConfig
{
    public static function moduleKey(): string
    {
        return 'mastodon';
    }

    public static function scheduleModel(): string
    {
        return MastodonAnalyticsSchedule::class;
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
