<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $schedule_id
 * @property CarbonImmutable $scheduled_for
 * @property CarbonImmutable|null $completed_at
 * @property array<string, mixed>|null $data
 * @property string|null $error_code
 * @property string $status
 * @property bool $is_manual
 * @property int $attempt_count
 * @property string|null $lease_token
 * @property CarbonImmutable|null $lease_until
 * @property-read User|null $user
 * @property-read SocialAnalyticsSchedule|NewsMediaReportSchedule|SiteIntelReportSchedule|null $schedule
 */
abstract class ScheduledReport extends Model
{
    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    protected $guarded = ['id'];

    public function scopeForUser(Builder $query, int $userId): void
    {
        $query->where('user_id', $userId);
    }

    public function scopeLeaseAvailable(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('lease_until')->orWhere('lease_until', '<=', now()));
    }

    /** @param Builder<static> $query */
    public function scopeAvailableForDispatch(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->leaseAvailable();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    abstract public function schedule(): BelongsTo;
}
