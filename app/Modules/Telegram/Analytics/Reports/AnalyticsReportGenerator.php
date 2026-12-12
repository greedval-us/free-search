<?php

namespace App\Modules\Telegram\Analytics\Reports;

use App\Models\ScheduledReport;
use App\Models\TelegramAnalyticsReport;
use App\Modules\Telegram\Analytics\Contracts\TelegramAnalyticsApplicationServiceInterface;
use App\Modules\Telegram\Analytics\Reports\Events\AnalyticsReportCompleted;
use App\Modules\Telegram\DTO\Request\TelegramAnalyticsParamsDTO;
use App\Modules\Telegram\Support\TelegramScoreProfiles;
use App\Support\Reports\Scheduling\ReportGenerationQuota;
use App\Support\Reports\Scheduling\SocialReportGenerator;
use Carbon\Carbon;

/** @extends SocialReportGenerator<TelegramAnalyticsReport> */
final readonly class AnalyticsReportGenerator extends SocialReportGenerator
{
    public function __construct(
        private TelegramAnalyticsApplicationServiceInterface $analytics,
        ReportGenerationQuota $quota,
        AnalyticsReportConfig $config,
    ) {
        parent::__construct($config, $quota, AnalyticsReportCompleted::class);
    }

    /** @param  TelegramAnalyticsReport  $report */
    protected function build(ScheduledReport $report): array
    {
        $timezone = $report->schedule->timezone;

        return $this->analytics->buildSummary(
            $report->user_id,
            new TelegramAnalyticsParamsDTO($report->target(), TelegramScoreProfiles::DEFAULT_PRIORITY, null),
            Carbon::instance($report->date_from)->setTimezone($timezone),
            Carbon::instance($report->date_to)->setTimezone($timezone),
        )->data;
    }
}
