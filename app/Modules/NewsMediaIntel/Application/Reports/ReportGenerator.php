<?php

namespace App\Modules\NewsMediaIntel\Application\Reports;

use App\Models\NewsMediaScheduledReport;
use App\Models\ScheduledReport;
use App\Modules\NewsMediaIntel\Application\Reports\Events\NewsMediaReportCompleted;
use App\Support\Reports\Scheduling\ScheduledReportGenerator;
use Illuminate\Validation\ValidationException;
use Throwable;

/** @extends ScheduledReportGenerator<NewsMediaScheduledReport> */
final readonly class ReportGenerator extends ScheduledReportGenerator
{
    public function __construct(private ReportSourceBuilder $source, ReportConfig $config)
    {
        parent::__construct($config, NewsMediaScheduledReport::class, 'news-media-report:', NewsMediaReportCompleted::class);
    }

    /** @param  NewsMediaScheduledReport  $report */
    protected function build(ScheduledReport $report): array
    {
        return $this->source->build($report);
    }

    protected function terminalReason(Throwable $exception): ?string
    {
        return match (true) {
            $exception instanceof ValidationException => 'invalid_options',
            $exception instanceof ReportException => $exception->reason,
            default => null,
        };
    }
}
