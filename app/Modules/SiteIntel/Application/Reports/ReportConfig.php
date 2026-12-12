<?php

namespace App\Modules\SiteIntel\Application\Reports;

use App\Support\Reports\ReportQueueSafety;
use App\Support\Reports\Scheduling\AnalyticsReportQueueConfig;

final class ReportConfig implements AnalyticsReportQueueConfig
{
    public function __construct(private readonly ReportQueueSafety $queues) {}

    public function maxTargets(): int
    {
        return $this->integer('max_targets');
    }

    public function integer(string $key): int
    {
        return max(1, (int) config('site_intel_reports.'.$key));
    }

    public static function queueTimeout(): int
    {
        // A zero timeout disables the worker timer. Never normalize it to a different value for validation.
        $timeout = (int) config('site_intel_reports.queue.timeout');
        if ($timeout < 1) {
            throw new ReportException('queue_unavailable');
        }

        return $timeout;
    }

    public function ensureQueue(): void
    {
        if (! $this->queues->supports((string) config('site_intel_reports.queue.connection'),
            self::queueTimeout(), $this->integer('lease_seconds'))) {
            throw new ReportException('queue_unavailable');
        }
    }
}
