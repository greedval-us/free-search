<?php

namespace App\Services\Dashboard;

use App\Models\RequestLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class DashboardChartService
{
    /**
     * @param  Builder<RequestLog>  $query
     * @return list<array{date: string, day: string, count: int}>
     */
    public function build(Builder $query, CarbonImmutable $now): array
    {
        $counts = $query->toBase()
            ->where('created_at', '>=', DashboardPeriod::Last7Days->start($now))
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS total')
            ->groupBy('day')
            ->pluck('total', 'day');

        return $this->series($now, $counts->all());
    }

    /** @return list<array{date: string, day: string, count: int}> */
    public function buildEmpty(CarbonImmutable $now): array
    {
        return $this->series($now, []);
    }

    /**
     * @param  array<string, int|string>  $counts
     * @return list<array{date: string, day: string, count: int}>
     */
    private function series(CarbonImmutable $now, array $counts): array
    {
        $result = [];
        for ($day = DashboardPeriod::Last7Days->start($now); $day->lte($now); $day = $day->addDay()) {
            $key = $day->toDateString();
            $result[] = [
                'date' => $key,
                'day' => $day->format('D'),
                'count' => (int) ($counts[$key] ?? 0),
            ];
        }

        return $result;
    }
}
