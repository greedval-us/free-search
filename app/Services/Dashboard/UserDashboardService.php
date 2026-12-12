<?php

namespace App\Services\Dashboard;

use App\Models\RequestLog;
use App\Models\User;
use App\Services\Dashboard\Contracts\ModulePinServiceInterface;
use App\Services\Dashboard\Contracts\SavedQueryServiceInterface;
use App\Services\Dashboard\Contracts\UserDashboardServiceInterface;
use App\Support\Activity\RequestLogSchemaInspector;
use App\Support\Dashboard\DashboardModuleRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class UserDashboardService implements UserDashboardServiceInterface
{
    public function __construct(
        private readonly DashboardFilterNormalizer $filterNormalizer,
        private readonly DashboardSummaryService $summaryService,
        private readonly DashboardActivityFeedService $activityFeedService,
        private readonly DashboardChartService $chartService,
        private readonly DashboardModuleRegistry $moduleRegistry,
        private readonly ModulePinServiceInterface $modulePinService,
        private readonly SavedQueryServiceInterface $savedQueryService,
        private readonly RequestLogSchemaInspector $schemaInspector,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(User $user, array $filters = []): array
    {
        $normalizedFilters = $this->filterNormalizer->normalize($filters);
        $now = CarbonImmutable::now();

        if (! $this->schemaInspector->hasExtendedSchema()) {
            return $this->emptyPayload($normalizedFilters, $now);
        }

        $baseQuery = $this->baseQueryForUser($user, $now);
        $pinnedModules = $this->modulePinService->listForUser($user);

        return [
            'summary' => $this->summaryService->buildSummary(clone $baseQuery, $now),
            ...$this->summaryService->buildModules(clone $baseQuery, $pinnedModules),
            'activity_feed' => $this->activityFeedService->build(clone $baseQuery, $normalizedFilters, $now),
            'chart' => $this->chartService->build(clone $baseQuery, $now),
            'saved_queries' => $this->savedQueryService->listForUser($user),
            'pinned_modules' => $pinnedModules,
            'filters' => $normalizedFilters,
            'available_modules' => $this->moduleRegistry->keys(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function emptyPayload(array $filters, CarbonImmutable $now): array
    {
        return [
            'summary' => [
                'total_actions' => 0,
                'actions_last_7_days' => 0,
                'actions_last_30_days' => 0,
                'active_days_last_30_days' => 0,
            ],
            'favorite_module' => null,
            'modules' => [],
            'activity_feed' => [],
            'chart' => $this->chartService->buildEmpty($now),
            'saved_queries' => [],
            'pinned_modules' => [],
            'filters' => $filters,
            'available_modules' => $this->moduleRegistry->keys(),
        ];
    }

    /**
     * @return Builder<RequestLog>
     */
    private function baseQueryForUser(User $user, CarbonImmutable $now): Builder
    {
        return RequestLog::query()
            ->whereBelongsTo($user)
            ->where('created_at', '<=', $now)
            ->whereNotNull('module_key')
            ->whereNotNull('query_preview')
            ->where('query_preview', '!=', '')
            ->whereColumn('query_preview', '!=', 'route_name');
    }
}
