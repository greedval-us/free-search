<?php

namespace App\Modules\Bluesky\Analytics\Reports;

use App\Models\BlueskyAnalyticsSchedule;
use App\Support\Reports\Scheduling\SocialReportConfig;
use Carbon\CarbonImmutable;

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

    public function collectionDeadline(): CarbonImmutable
    {
        $seconds = self::timeout() - $this->integer('http.completion_reserve_seconds');

        return CarbonImmutable::now()->addSeconds(max(0, $seconds));
    }

    public function retryDelayMilliseconds(): int
    {
        return max(0, (int) config(self::group().'.http.retry_delay_milliseconds'));
    }
}
