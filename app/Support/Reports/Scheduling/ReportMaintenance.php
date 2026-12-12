<?php

namespace App\Support\Reports\Scheduling;

use DateTimeInterface;
use Illuminate\Support\Facades\Schedule;

final class ReportMaintenance
{
    private const PHASE_SECONDS = 45;

    // The three phases admit work for at most 135 seconds. Leave room for the
    // last transaction, queue operation or listener in each phase to finish.
    private const LOCK_MINUTES = 5;

    public static function schedule(string $command): void
    {
        Schedule::command($command)->everyMinute()->withoutOverlapping(self::LOCK_MINUTES);
    }

    public static function phaseDeadline(): DateTimeInterface
    {
        return now()->addSeconds(self::PHASE_SECONDS);
    }
}
