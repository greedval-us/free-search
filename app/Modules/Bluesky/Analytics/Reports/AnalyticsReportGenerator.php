<?php

namespace App\Modules\Bluesky\Analytics\Reports;

use App\Models\BlueskyAnalyticsReport;
use App\Models\ScheduledReport;
use App\Modules\Bluesky\Analytics\Reports\Events\AnalyticsReportCompleted;
use App\Support\Reports\Scheduling\ReportGenerationQuota;
use App\Support\Reports\Scheduling\SocialReportGenerator;

/** @extends SocialReportGenerator<BlueskyAnalyticsReport> */
final readonly class AnalyticsReportGenerator extends SocialReportGenerator
{
    public function __construct(
        private ScheduledBlueskyAnalytics $analytics,
        ReportGenerationQuota $quota,
        AnalyticsReportConfig $config,
    ) {
        parent::__construct($config, $quota, AnalyticsReportCompleted::class);
    }

    /** @param  BlueskyAnalyticsReport  $report */
    protected function build(ScheduledReport $report): array
    {
        return $this->analytics->build(
            $report->target(),
            $report->date_from->utc(),
            $report->date_to->utc(),
            $report->schedule->timezone,
        );
    }
}
