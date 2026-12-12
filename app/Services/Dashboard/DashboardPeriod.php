<?php

namespace App\Services\Dashboard;

use Carbon\CarbonImmutable;

enum DashboardPeriod: string
{
    case Last7Days = '7d';
    case Last30Days = '30d';
    case Last90Days = '90d';

    public function start(CarbonImmutable $now): CarbonImmutable
    {
        $days = match ($this) {
            self::Last7Days => 7,
            self::Last30Days => 30,
            self::Last90Days => 90,
        };

        // The current calendar day is included in each period.
        return $now->startOfDay()->subDays($days - 1);
    }
}
