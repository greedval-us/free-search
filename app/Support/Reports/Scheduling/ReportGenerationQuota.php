<?php

namespace App\Support\Reports\Scheduling;

use App\Models\ScheduledAnalyticsReport;
use App\Models\SiteIntelScheduledReport;
use App\Services\Access\Contracts\FeatureAccessServiceInterface;

final readonly class ReportGenerationQuota
{
    public function __construct(private FeatureAccessServiceInterface $access) {}

    public function check(ScheduledAnalyticsReport|SiteIntelScheduledReport $report, string $resource, bool $charge): ?string
    {
        $user = $report->user;
        if ($user === null) {
            return 'account_unavailable';
        }

        if (! $this->access->inspect($user, $resource, false)->allowed) {
            return 'access_denied';
        }
        if (! $charge || $report->quota_charged) {
            return null;
        }

        $decision = $this->access->consumeResource($user, $resource);
        if (! $decision->allowed) {
            return 'access_denied';
        }

        $report->quota_charged = true;
        $report->quota_charged_at = now();
        $report->quota_receipt_id = $decision->receipt?->id;

        return null;
    }

    public function refund(ScheduledAnalyticsReport|SiteIntelScheduledReport $report): void
    {
        $timezone = config('app.timezone');
        if ($report->quota_charged && $report->user !== null && $report->quota_charged_at !== null
            && $report->quota_charged_at->setTimezone($timezone)->isSameDay(now($timezone))) {
            $this->access->refund($report->user, $report->quota_receipt_id);
        }

        $report->quota_charged = false;
    }
}
