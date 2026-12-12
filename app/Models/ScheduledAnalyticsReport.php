<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * @property CarbonImmutable $date_from
 * @property CarbonImmutable $date_to
 * @property bool $quota_charged
 * @property CarbonImmutable|null $quota_charged_at
 * @property string|null $quota_receipt_id
 */
abstract class ScheduledAnalyticsReport extends ScheduledReport
{
    protected $hidden = [
        'data', 'lease_token', 'lease_until', 'quota_charged', 'quota_charged_at',
        'quota_receipt_id', 'completion_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'scheduled_for' => 'immutable_datetime',
            'date_from' => 'immutable_datetime',
            'date_to' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'lease_until' => 'immutable_datetime',
            'available_at' => 'immutable_datetime',
            'attempt_count' => 'integer',
            'quota_charged' => 'boolean',
            'is_manual' => 'boolean',
            'quota_charged_at' => 'immutable_datetime',
            'completion_notified_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<static> $query */
    public function scopeHistoryForUser(Builder $query, int $userId): void
    {
        $query->forUser($userId)->with('schedule')
            ->select([
                'id', 'schedule_id', 'user_id', $this->targetColumn(), 'scheduled_for',
                'date_from', 'date_to', 'status', 'error_code', 'completed_at',
            ])->latest('id');
    }

    public function target(): string
    {
        return $this->getAttribute($this->targetColumn());
    }

    abstract public function targetColumn(): string;
}
