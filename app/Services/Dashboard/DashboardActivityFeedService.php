<?php

namespace App\Services\Dashboard;

use App\Models\RequestLog;
use App\Support\Activity\RequestLogRunUrlBuilder;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Builder;

class DashboardActivityFeedService
{
    private const FEED_LIMIT = 60;

    public function __construct(
        private readonly RequestLogRunUrlBuilder $runUrlBuilder,
    ) {}

    /**
     * @param  Builder<RequestLog>  $query
     * @param  array<string, string>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function build(Builder $query, array $filters, CarbonImmutable $now): array
    {
        return $this->applyFilters($query, $filters, $now)
            ->latest('created_at')
            ->latest('id')
            ->limit(self::FEED_LIMIT)
            ->get(['id', 'module_key', 'query_preview', 'created_at', 'path', 'method', 'request_data'])
            ->map(function (RequestLog $record): array {
                $moduleKey = is_string($record->module_key) ? $record->module_key : 'unknown';
                $payload = is_array($record->request_data) ? $record->request_data : [];

                return [
                    'request_log_id' => $record->id,
                    'module_key' => $moduleKey,
                    'query_preview' => $record->query_preview ?: '',
                    'at' => $record->created_at?->toIso8601String(),
                    'run_url' => $this->runUrlBuilder->build(
                        path: $record->path,
                        method: $record->method,
                        payload: $payload,
                    ),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Builder<RequestLog>  $query
     * @param  array<string, string>  $filters
     * @return Builder<RequestLog>
     */
    private function applyFilters(Builder $query, array $filters, CarbonImmutable $now): Builder
    {
        if ($filters['module_key'] !== '') {
            $query->where('module_key', $filters['module_key']);
        }

        if ($filters['query'] !== '') {
            $query->where('query_preview', 'like', '%'.$filters['query'].'%');
        }

        $hasExplicitDates = $filters['date_from'] !== '' || $filters['date_to'] !== '';

        if (! $hasExplicitDates) {
            $period = DashboardPeriod::from($filters['period']);

            return $query->where('created_at', '>=', $period->start($now));
        }

        if ($filters['date_from'] !== '') {
            try {
                $query->where('created_at', '>=', CarbonImmutable::parse($filters['date_from'])->startOfDay());
            } catch (InvalidFormatException) {
                // Keep query without date_from filter when date is invalid.
            }
        }

        if ($filters['date_to'] !== '') {
            try {
                $query->where('created_at', '<=', CarbonImmutable::parse($filters['date_to'])->endOfDay());
            } catch (InvalidFormatException) {
                // Keep query without date_to filter when date is invalid.
            }
        }

        return $query;
    }
}
