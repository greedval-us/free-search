<?php

namespace App\Support\Reports\Scheduling;

use App\Exceptions\PublicException;
use App\Models\SocialAnalyticsSchedule;
use App\Support\Reports\ReportQueueSafety;

abstract class SocialReportConfig implements AnalyticsReportQueueConfig
{
    public const DEFAULTS = [
        'max_schedules' => 5,
        'list_page_size' => 20,
        'dispatch_batch' => 100,
        'catchup_per_schedule' => 10,
        'max_attempts' => 3,
        'retry_seconds' => 300,
        'lease_seconds' => 300,
    ];

    public const DEFAULT_QUEUE_TIMEOUT = 120;

    abstract public static function moduleKey(): string;

    /** @return class-string<SocialAnalyticsSchedule> */
    abstract public static function scheduleModel(): string;

    public function __construct(private readonly ReportQueueSafety $queues) {}

    abstract public static function error(string $reason): PublicException;

    public static function group(): string
    {
        return static::moduleKey().'_analytics_reports';
    }

    public static function timeout(): int
    {
        $timeout = (int) config(static::group().'.queue.timeout');
        if ($timeout < 1) {
            throw static::error('queue_unavailable');
        }

        return $timeout;
    }

    public function integer(string $key): int
    {
        return max(1, (int) config(static::group().'.'.$key));
    }

    public function timezone(): string
    {
        return (string) config(static::group().'.timezone', config('app.timezone'));
    }

    public function ensureQueue(): void
    {
        if (! $this->queues->supports((string) config(static::group().'.queue.connection'),
            static::timeout(), $this->integer('lease_seconds'))) {
            throw static::error('queue_unavailable');
        }
    }
}
