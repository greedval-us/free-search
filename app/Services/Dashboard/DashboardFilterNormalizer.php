<?php

namespace App\Services\Dashboard;

use App\Support\Dashboard\DashboardModuleRegistry;

class DashboardFilterNormalizer
{
    public function __construct(
        private readonly DashboardModuleRegistry $moduleRegistry,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    public function normalize(array $filters): array
    {
        $moduleKey = (string) ($filters['module_key'] ?? '');
        $query = trim((string) ($filters['query'] ?? ''));
        $period = DashboardPeriod::tryFrom((string) ($filters['period'] ?? '')) ?? DashboardPeriod::Last30Days;
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));

        if (! $this->moduleRegistry->isSupported($moduleKey)) {
            $moduleKey = '';
        }

        return [
            'module_key' => $moduleKey,
            'query' => mb_substr($query, 0, 120),
            'period' => $period->value,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];
    }
}
