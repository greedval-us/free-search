<?php

namespace App\Services\Dashboard;

use App\Models\RequestLog;
use App\Support\Dashboard\DashboardModuleRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class DashboardSummaryService
{
    private const MODULE_LIMIT = 12;

    public function __construct(
        private readonly DashboardModuleRegistry $moduleRegistry,
    ) {}

    /**
     * @param  Builder<RequestLog>  $query
     * @return array<string, int>
     */
    public function buildSummary(Builder $query, CarbonImmutable $now): array
    {
        $weekStart = DashboardPeriod::Last7Days->start($now);
        $monthStart = DashboardPeriod::Last30Days->start($now);
        $counts = $query->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN created_at >= ? THEN 1 END) AS weekly', [$weekStart])
            ->selectRaw('COUNT(CASE WHEN created_at >= ? THEN 1 END) AS monthly', [$monthStart])
            ->selectRaw('COUNT(DISTINCT CASE WHEN created_at >= ? THEN DATE(created_at) END) AS active_days', [$monthStart])
            ->first();

        return [
            'total_actions' => (int) $counts->total,
            'actions_last_7_days' => (int) $counts->weekly,
            'actions_last_30_days' => (int) $counts->monthly,
            'active_days_last_30_days' => (int) $counts->active_days,
        ];
    }

    /**
     * @param  Builder<RequestLog>  $query
     * @param  array<int, string>  $pinnedModules
     * @return array{favorite_module: array{key: string, total: int}|null, modules: list<array<string, mixed>>}
     */
    public function buildModules(Builder $query, array $pinnedModules): array
    {
        $rows = $query->toBase()
            ->selectRaw('module_key, COUNT(*) AS total, MAX(created_at) AS last_at')
            ->groupBy('module_key')
            ->orderByDesc('total')
            ->orderBy('module_key')
            ->limit(self::MODULE_LIMIT)
            ->get();

        $favorite = $rows->first();
        $cards = $rows->map(fn (object $row): array => [
            'key' => $row->module_key,
            'count' => (int) $row->total,
            'last_at' => CarbonImmutable::parse($row->last_at)->toIso8601String(),
            'url' => $this->moduleRegistry->resolveUrl($row->module_key),
            'is_pinned' => in_array($row->module_key, $pinnedModules, true),
        ]);

        return [
            'favorite_module' => $favorite === null ? null : [
                'key' => $favorite->module_key,
                'total' => (int) $favorite->total,
            ],
            'modules' => $cards->sortByDesc('is_pinned')->values()->all(),
        ];
    }
}
