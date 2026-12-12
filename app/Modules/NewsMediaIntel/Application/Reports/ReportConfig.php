<?php

namespace App\Modules\NewsMediaIntel\Application\Reports;

use App\Support\Reports\ReportQueueSafety;
use App\Support\Reports\Scheduling\AnalyticsReportQueueConfig;

final class ReportConfig implements AnalyticsReportQueueConfig
{
    public function __construct(private readonly ReportQueueSafety $queues) {}

    public function maxQueries(): int
    {
        return min(3, $this->integer('max_queries'));
    }

    public function integer(string $key): int
    {
        return max(1, (int) config('news_media_reports.'.$key));
    }

    public static function queueTimeout(): int
    {
        // A zero timeout disables the worker timer. Never normalize it to a different value for validation.
        $timeout = (int) config('news_media_reports.queue.timeout');
        if ($timeout < 1) {
            throw new ReportException('queue_unavailable');
        }

        return $timeout;
    }

    public function ensureQueue(): void
    {
        if (! $this->queues->supports((string) config('news_media_reports.queue.connection'),
            self::queueTimeout(), $this->integer('lease_seconds'))) {
            throw new ReportException('queue_unavailable');
        }
    }
}
