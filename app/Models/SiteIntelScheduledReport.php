<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $target_url
 * @property string $report_type
 * @property bool $quota_charged
 * @property CarbonImmutable|null $quota_charged_at
 * @property string|null $quota_receipt_id
 */
class SiteIntelScheduledReport extends ScheduledReport
{
    protected $table = 'site_intel_scheduled_reports';

    public function resourceKey(): string
    {
        return 'site-intel.'.$this->report_type;
    }

    protected $hidden = ['data', 'lease_token', 'lease_until', 'quota_charged', 'quota_charged_at', 'quota_receipt_id', 'completion_notified_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'crawl_limit' => 'integer', 'scheduled_for' => 'immutable_datetime', 'date_from' => 'immutable_datetime',
            'date_to' => 'immutable_datetime', 'completed_at' => 'immutable_datetime',
            'lease_until' => 'immutable_datetime', 'available_at' => 'immutable_datetime',
            'attempt_count' => 'integer', 'quota_charged' => 'boolean', 'is_manual' => 'boolean',
            'quota_charged_at' => 'immutable_datetime', 'completion_notified_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<SiteIntelReportSchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(SiteIntelReportSchedule::class, 'schedule_id')->withTrashed();
    }
}
