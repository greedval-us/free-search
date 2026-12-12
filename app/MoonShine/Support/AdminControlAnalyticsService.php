<?php

declare(strict_types=1);

namespace App\MoonShine\Support;

use App\Models\FailedJob;
use App\Models\ParserRun;
use App\Models\QueueJob;
use App\Models\RequestLog;
use App\Models\User;
use App\Models\UserSubscription;
use App\Modules\ParserSupport\Enums\ParserRunStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AdminControlAnalyticsService
{
    public function __construct(
        private readonly AdminDashboardConfig $config,
    ) {}

    /**
     * @return array<string, int|float>
     */
    public function snapshot(): array
    {
        $now = CarbonImmutable::now();
        $dayAgo = $now->subDay();
        $weekAgo = $now->subDays(7);
        $monthAgo = $now->subDays(30);

        $users = User::query()->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN created_at >= ? THEN 1 END) AS registered_24h', [$dayAgo])
            ->selectRaw('COUNT(CASE WHEN created_at >= ? THEN 1 END) AS registered_7d', [$weekAgo])
            ->selectRaw('COUNT(CASE WHEN created_at >= ? THEN 1 END) AS registered_30d', [$monthAgo])
            ->selectRaw('COUNT(CASE WHEN is_blocked = ? THEN 1 END) AS blocked', [true])
            ->first();

        $paidSubscriptions = UserSubscription::query()
            ->whereIn('plan', [User::SUBSCRIPTION_PLAN_PLUS, User::SUBSCRIPTION_PLAN_PRO])
            ->select('user_id', 'plan')
            ->selectRaw(
                'CASE WHEN status = ? AND starts_at <= ? AND ends_at > ? THEN user_id END AS active_user_id',
                [UserSubscription::STATUS_ACTIVE, $now, $now],
            );
        $paid = DB::query()->fromSub($paidSubscriptions, 'paid_subscriptions')
            ->selectRaw('COUNT(DISTINCT user_id) AS total')
            ->selectRaw('COUNT(DISTINCT active_user_id) AS active')
            ->selectRaw('COUNT(DISTINCT CASE WHEN plan = ? THEN active_user_id END) AS plus_active', [User::SUBSCRIPTION_PLAN_PLUS])
            ->selectRaw('COUNT(DISTINCT CASE WHEN plan = ? THEN active_user_id END) AS pro_active', [User::SUBSCRIPTION_PLAN_PRO])
            ->first();

        // Keep the all-time count separate so the other metrics can use the created_at index.
        $requestsTotal = RequestLog::query()->count();
        $requests = RequestLog::query()->toBase()
            ->where('created_at', '>=', $monthAgo)
            ->selectRaw('COUNT(*) AS requests_30d')
            ->selectRaw('COUNT(CASE WHEN created_at >= ? THEN 1 END) AS requests_7d', [$weekAgo])
            ->selectRaw('COUNT(CASE WHEN created_at >= ? THEN 1 END) AS requests_24h', [$dayAgo])
            ->selectRaw('COUNT(DISTINCT CASE WHEN created_at >= ? THEN user_id END) AS users_7d', [$weekAgo])
            ->selectRaw('COUNT(DISTINCT CASE WHEN created_at >= ? THEN user_id END) AS users_24h', [$dayAgo])
            ->selectRaw('COUNT(CASE WHEN created_at >= ? AND status_code BETWEEN 400 AND 499 THEN 1 END) AS errors_4xx', [$dayAgo])
            ->selectRaw('COUNT(CASE WHEN created_at >= ? AND status_code BETWEEN 500 AND 599 THEN 1 END) AS errors_5xx', [$dayAgo])
            ->selectRaw("COUNT(DISTINCT NULLIF(module_key, '')) AS modules_30d")
            ->selectRaw('AVG(CASE WHEN created_at >= ? THEN response_time END) AS avg_response_ms', [$dayAgo])
            ->first();

        $jobs = QueueJob::query()->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN available_at <= ? AND (reserved_at IS NULL OR reserved_at = 0) THEN 1 END) AS ready', [$now->timestamp])
            ->selectRaw('COUNT(CASE WHEN reserved_at > 0 THEN 1 END) AS in_progress')
            ->first();
        $failedJobs = FailedJob::query()->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN failed_at >= ? THEN 1 END) AS failed_24h', [$dayAgo])
            ->first();
        $runs = ParserRun::query()->toBase()
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS active', [ParserRunStatus::Running->value])
            ->selectRaw('COUNT(CASE WHEN status = ? AND finished_at >= ? THEN 1 END) AS completed_24h', [ParserRunStatus::Completed->value, $dayAgo])
            ->selectRaw('COUNT(CASE WHEN status = ? AND finished_at >= ? THEN 1 END) AS failed_24h', [ParserRunStatus::Failed->value, $dayAgo])
            ->first();

        return [
            'users_total' => (int) $users->total,
            'users_registered_24h' => (int) $users->registered_24h,
            'users_registered_7d' => (int) $users->registered_7d,
            'users_registered_30d' => (int) $users->registered_30d,
            'users_paid_total' => (int) $paid->total,
            'users_paid_active' => (int) $paid->active,
            'users_plus_active' => (int) $paid->plus_active,
            'users_pro_active' => (int) $paid->pro_active,
            'users_blocked' => (int) $users->blocked,
            'users_active_24h' => (int) $requests->users_24h,
            'users_active_7d' => (int) $requests->users_7d,
            'requests_total' => $requestsTotal,
            'requests_24h' => (int) $requests->requests_24h,
            'requests_7d' => (int) $requests->requests_7d,
            'requests_30d' => (int) $requests->requests_30d,
            'errors_4xx_24h' => (int) $requests->errors_4xx,
            'errors_5xx_24h' => (int) $requests->errors_5xx,
            'queue_jobs_total' => (int) $jobs->total,
            'queue_jobs_ready' => (int) $jobs->ready,
            'queue_jobs_in_progress' => (int) $jobs->in_progress,
            'failed_jobs_total' => (int) $failedJobs->total,
            'failed_jobs_24h' => (int) $failedJobs->failed_24h,
            'parser_runs_active' => (int) $runs->active,
            'parser_runs_completed_24h' => (int) $runs->completed_24h,
            'parser_runs_failed_24h' => (int) $runs->failed_24h,
            'modules_used_30d' => (int) $requests->modules_30d,
            'avg_response_ms_24h' => round((float) $requests->avg_response_ms, 2),
        ];
    }

    /**
     * @return array<int, array{
     *   module_label: string,
     *   requests_count: int,
     *   users_count: int,
     *   errors_4xx: int,
     *   errors_5xx: int
     * }>
     */
    public function topModules(int $days = 30, int $limit = 8): array
    {
        $moduleLabelExpression = "COALESCE(NULLIF(module_key, ''), 'unknown')";

        $source = RequestLog::query()
            ->selectRaw("{$moduleLabelExpression} as module_label")
            ->addSelect('user_id', 'status_code');

        if ($days > 0) {
            $source->where('created_at', '>=', CarbonImmutable::now()->subDays($days));
        }

        $query = DB::query()
            ->fromSub($source, 'module_requests')
            ->select('module_label')
            ->selectRaw('COUNT(*) as requests_count')
            ->selectRaw('COUNT(DISTINCT user_id) as users_count')
            ->selectRaw('SUM(CASE WHEN status_code BETWEEN 400 AND 499 THEN 1 ELSE 0 END) as errors_4xx')
            ->selectRaw('SUM(CASE WHEN status_code BETWEEN 500 AND 599 THEN 1 ELSE 0 END) as errors_5xx')
            ->groupBy('module_label')
            ->orderByDesc('requests_count')
            ->limit($limit);

        /** @var Collection<int, object> $rows */
        $rows = $query->get();

        return $rows
            ->map(static fn (object $row): array => [
                'module_label' => (string) $row->module_label,
                'requests_count' => (int) $row->requests_count,
                'users_count' => (int) $row->users_count,
                'errors_4xx' => (int) $row->errors_4xx,
                'errors_5xx' => (int) $row->errors_5xx,
            ])
            ->toArray();
    }

    /**
     * @param  array<string, int|float>  $snapshot
     */
    public function healthStatus(array $snapshot): string
    {
        if (
            (int) ($snapshot['errors_5xx_24h'] ?? 0) > 0
            || (int) ($snapshot['failed_jobs_24h'] ?? 0) > 0
            || (int) ($snapshot['parser_runs_failed_24h'] ?? 0) > 0
        ) {
            return 'attention';
        }

        $requests = (int) ($snapshot['requests_24h'] ?? 0);
        $errors = (int) ($snapshot['errors_4xx_24h'] ?? 0);
        $errorRate = $requests > 0 ? ($errors / $requests) * 100 : 0.0;

        if (
            (int) ($snapshot['queue_jobs_ready'] ?? 0) >= $this->config->queueBacklogWarning
            || (float) ($snapshot['avg_response_ms_24h'] ?? 0) >= $this->config->slowResponseMilliseconds
            || $errorRate >= $this->config->errorRateWarningPercent
        ) {
            return 'warning';
        }

        return 'healthy';
    }

    /**
     * @return array<int, array{
     *   date: string,
     *   registrations_count: int,
     *   requests_count: int,
     *   active_users_count: int
     * }>
     */
    public function dailyActivity(int $days = 7): array
    {
        $days = max($days, 1);

        $start = CarbonImmutable::today()->subDays($days - 1);

        /** @var Collection<string, object> $requestRows */
        $requestRows = RequestLog::query()
            ->selectRaw('date(created_at) as day')
            ->selectRaw('COUNT(*) as requests_count')
            ->selectRaw('COUNT(DISTINCT user_id) as active_users_count')
            ->where('created_at', '>=', $start)
            ->groupByRaw('date(created_at)')
            ->get()
            ->keyBy('day');

        /** @var Collection<string, object> $userRows */
        $userRows = User::query()
            ->selectRaw('date(created_at) as day')
            ->selectRaw('COUNT(*) as registrations_count')
            ->where('created_at', '>=', $start)
            ->groupByRaw('date(created_at)')
            ->get()
            ->keyBy('day');

        $result = [];

        for ($date = $start; $date->lte(CarbonImmutable::today()); $date = $date->addDay()) {
            $key = $date->format('Y-m-d');
            $requestRow = $requestRows->get($key);
            $userRow = $userRows->get($key);

            $result[] = [
                'date' => $date->format('d.m.Y'),
                'registrations_count' => (int) ($userRow->registrations_count ?? 0),
                'requests_count' => (int) ($requestRow->requests_count ?? 0),
                'active_users_count' => (int) ($requestRow->active_users_count ?? 0),
            ];
        }

        return $result;
    }
}
