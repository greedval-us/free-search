<?php

namespace App\Modules\Mastodon\Analytics\Reports;

use App\Services\Access\Contracts\FeatureAccessServiceInterface;
use App\Support\PublicMastodonAccount;
use App\Support\Reports\Scheduling\AnalyticsReportPeriod;
use App\Support\Reports\Scheduling\ReportScheduleLifecycle;
use App\Support\Reports\Scheduling\SocialReportScheduleService;

final readonly class AnalyticsReportScheduleService extends SocialReportScheduleService
{
    public function __construct(
        AnalyticsReportPeriod $period,
        AnalyticsReportScheduler $scheduler,
        FeatureAccessServiceInterface $access,
        ReportScheduleLifecycle $lifecycle,
    ) {
        parent::__construct($period, $scheduler, $access, $lifecycle);
    }

    protected function normalizeTarget(mixed $input): ?string
    {
        return PublicMastodonAccount::normalize($input);
    }
}
