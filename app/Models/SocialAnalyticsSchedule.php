<?php

namespace App\Models;

use App\Support\Reports\Scheduling\ReportInterval;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property bool $send_to_bot
 * @property CarbonImmutable|null $created_at
 * @property string $interval
 * @property string $send_time
 * @property string $timezone
 * @property bool $enabled
 * @property CarbonImmutable|null $next_run_at
 */
abstract class SocialAnalyticsSchedule extends Model
{
    use SoftDeletes;

    public const INTERVALS = ReportInterval::VALUES;

    protected $guarded = ['id'];

    abstract public static function targetsColumn(): string;

    /** @return class-string<ScheduledAnalyticsReport> */
    abstract public static function reportModel(): string;

    public function scopeForUser(Builder $query, int $userId): void
    {
        $query->where('user_id', $userId);
    }

    protected function casts(): array
    {
        return [static::targetsColumn() => 'array', 'enabled' => 'boolean', 'send_to_bot' => 'boolean',
            'next_run_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(static::reportModel(), 'schedule_id');
    }
}
