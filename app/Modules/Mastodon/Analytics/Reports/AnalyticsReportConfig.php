<?php

namespace App\Modules\Mastodon\Analytics\Reports;

use App\Models\MastodonAnalyticsSchedule;
use App\Support\Reports\Scheduling\SocialReportConfig;

final class AnalyticsReportConfig extends SocialReportConfig
{
    public const MODULE = 'mastodon';

    public const SCHEDULE = MastodonAnalyticsSchedule::class;

    public static function error(string $reason): AnalyticsReportException
    {
        return new AnalyticsReportException($reason);
    }

    public function maxAccounts(): int
    {
        return $this->integer('max_accounts');
    }
}
