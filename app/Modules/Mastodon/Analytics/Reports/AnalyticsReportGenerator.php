<?php

namespace App\Modules\Mastodon\Analytics\Reports;

use App\Models\MastodonAnalyticsReport;
use App\Models\ScheduledReport;
use App\Modules\Mastodon\Analytics\Reports\Events\AnalyticsReportCompleted;
use App\Support\Reports\Scheduling\ReportGenerationQuota;
use App\Support\Reports\Scheduling\SocialReportGenerator;

/** @extends SocialReportGenerator<MastodonAnalyticsReport> */
final readonly class AnalyticsReportGenerator extends SocialReportGenerator
{
    public function __construct(
        private ScheduledMastodonAnalytics $analytics,
        ReportGenerationQuota $quota,
        AnalyticsReportConfig $config,
    ) {
        parent::__construct($config, $quota, AnalyticsReportCompleted::class);
    }

    /** @param  MastodonAnalyticsReport  $report */
    protected function build(ScheduledReport $report): array
    {
        return $this->analytics->build(
            $report->target(),
            $report->date_from->utc(),
            $report->date_to->utc()->endOfSecond(),
            $report->schedule->timezone,
        );
    }
}
