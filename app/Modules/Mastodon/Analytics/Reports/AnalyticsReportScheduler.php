<?php

namespace App\Modules\Mastodon\Analytics\Reports;

use App\Modules\Mastodon\Analytics\Reports\Jobs\GenerateAnalyticsReport;
use App\Support\Reports\Scheduling\AnalyticsReportDispatcher;
use App\Support\Reports\Scheduling\AnalyticsReportPeriod;
use App\Support\Reports\Scheduling\SocialReportScheduler;

final readonly class AnalyticsReportScheduler extends SocialReportScheduler
{
    public function __construct(
        AnalyticsReportConfig $config,
        AnalyticsReportPeriod $period,
        AnalyticsReportGenerator $generator,
        AnalyticsReportDispatcher $dispatcher,
    ) {
        parent::__construct($config, $period, $generator, $dispatcher, GenerateAnalyticsReport::class);
    }
}
