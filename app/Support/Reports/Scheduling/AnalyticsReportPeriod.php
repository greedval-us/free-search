<?php

namespace App\Support\Reports\Scheduling;

use App\Models\SocialAnalyticsSchedule;
use Carbon\CarbonImmutable;

final readonly class AnalyticsReportPeriod
{
    public function __construct(private ReportCalendar $calendar) {}

    public function firstRun(string $interval, string $time, string $timezone): CarbonImmutable
    {
        return $this->calendar->firstRun($interval, $time, $timezone);
    }

    public function nextRun(SocialAnalyticsSchedule $schedule, CarbonImmutable $scheduledFor): CarbonImmutable
    {
        return $this->calendar->nextRun($schedule->interval, $schedule->send_time, $schedule->timezone, $scheduledFor);
    }

    /** @return array{date_from: CarbonImmutable, date_to: CarbonImmutable} */
    public function range(SocialAnalyticsSchedule $schedule, CarbonImmutable $scheduledFor): array
    {
        return $this->calendar->historyRange($schedule->interval, $schedule->timezone, $scheduledFor);
    }
}
