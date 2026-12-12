<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property string $query */
class NewsMediaScheduledReport extends ScheduledReport
{
    protected $hidden = ['data', 'lease_token', 'lease_until', 'completion_notified_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'competitors' => 'array', 'search_options' => 'array',
            'scheduled_for' => 'immutable_datetime', 'completed_at' => 'immutable_datetime',
            'lease_until' => 'immutable_datetime', 'available_at' => 'immutable_datetime',
            'attempt_count' => 'integer', 'is_manual' => 'boolean', 'completion_notified_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<NewsMediaReportSchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(NewsMediaReportSchedule::class, 'schedule_id')->withTrashed();
    }
}
