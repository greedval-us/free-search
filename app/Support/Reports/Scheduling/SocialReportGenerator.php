<?php

namespace App\Support\Reports\Scheduling;

use App\Exceptions\Public\ExternalServiceRequestException;
use App\Models\ScheduledAnalyticsReport;
use App\Models\ScheduledReport;

/**
 * @template TReport of ScheduledAnalyticsReport
 *
 * @extends ScheduledReportGenerator<TReport>
 */
abstract readonly class SocialReportGenerator extends ScheduledReportGenerator implements SocialReportWorker
{
    private string $module;

    /** @param  class-string  $completionEvent */
    protected function __construct(SocialReportConfig $config, private ReportGenerationQuota $quota, string $completionEvent)
    {
        $schedule = $config::scheduleModel();
        $this->module = $config::moduleKey();
        parent::__construct($config, $schedule::reportModel(), $this->module.'-analytics-report:', $completionEvent);
    }

    /** @param  TReport  $report */
    final protected function accessFailure(ScheduledReport $report, bool $charge): ?string
    {
        return $this->quota->check($report, $this->module.'.analytics', $charge);
    }

    /** @param  TReport  $report */
    final protected function refund(ScheduledReport $report): void
    {
        $this->quota->refund($report);
    }

    final protected function terminalReason(\Throwable $exception): ?string
    {
        if (! $exception instanceof ExternalServiceRequestException) {
            return null;
        }

        return match ($exception->errorCode()) {
            $this->module.'_analytics_collection_limit' => 'collection_limit',
            $this->module.'_analytics_pagination_stalled' => 'pagination_stalled',
            default => null,
        };
    }
}
