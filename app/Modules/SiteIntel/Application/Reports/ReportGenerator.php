<?php

namespace App\Modules\SiteIntel\Application\Reports;

use App\Exceptions\Public\PublicValidationException;
use App\Models\ScheduledReport;
use App\Models\SiteIntelReportSchedule;
use App\Models\SiteIntelScheduledReport;
use App\Modules\SiteIntel\Application\Reports\Events\SiteIntelReportCompleted;
use App\Support\Reports\Scheduling\ReportGenerationQuota;
use App\Support\Reports\Scheduling\ScheduledReportGenerator;
use Throwable;

/** @extends ScheduledReportGenerator<SiteIntelScheduledReport> */
final readonly class ReportGenerator extends ScheduledReportGenerator
{
    public function __construct(
        private ReportSourceBuilder $source,
        private ReportGenerationQuota $quota,
        ReportConfig $config,
    ) {
        parent::__construct($config, SiteIntelScheduledReport::class, 'site-intel-report:', SiteIntelReportCompleted::class);
    }

    /** @param  SiteIntelScheduledReport  $report */
    protected function build(ScheduledReport $report): array
    {
        return $this->source->build($report);
    }

    /** @param  SiteIntelScheduledReport  $report */
    protected function accessFailure(ScheduledReport $report, bool $charge): ?string
    {
        if (! in_array($report->report_type, SiteIntelReportSchedule::TYPES, true)) {
            return 'invalid_type';
        }

        return $this->quota->check($report, $report->resourceKey(), $charge);
    }

    /** @param  SiteIntelScheduledReport  $report */
    protected function refund(ScheduledReport $report): void
    {
        $this->quota->refund($report);
    }

    protected function terminalReason(Throwable $exception): ?string
    {
        if ($exception instanceof PublicValidationException && $exception->errorCode() === 'site_intel_invalid_target') {
            return 'invalid_target';
        }

        return $exception instanceof ReportException ? $exception->reason : null;
    }
}
