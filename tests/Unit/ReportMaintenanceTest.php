<?php

namespace Tests\Unit;

use App\Support\Reports\Scheduling\ReportMaintenance;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

final class ReportMaintenanceTest extends TestCase
{
    public function test_abandoned_report_mutexes_expire_after_five_minutes(): void
    {
        $this->freezeTime();
        $events = collect(app(Schedule::class)->events())->filter(
            static fn (Event $event): bool => str_contains($event->command ?? '', 'reports-maintain'),
        );

        $this->assertCount(6, $events);
        foreach ($events as $event) {
            $this->assertSame('* * * * *', $event->expression);
            $this->assertTrue($event->withoutOverlapping);
            $this->assertSame(5, $event->expiresAt);
            $this->assertFalse($event->shouldSkipDueToOverlapping());
        }

        $this->travel(299)->seconds();
        foreach ($events as $event) {
            $this->assertTrue($event->shouldSkipDueToOverlapping());
        }

        $this->travel(1)->second();
        foreach ($events as $event) {
            $this->assertFalse($event->shouldSkipDueToOverlapping());
        }
    }

    public function test_a_slow_batch_finishes_the_current_item_and_leaves_time_for_the_next_phase(): void
    {
        $this->freezeTime();
        $items = collect([1, 2])->lazy();
        $seen = [];

        $items->takeUntilTimeout(ReportMaintenance::phaseDeadline())->each(function (int $item) use (&$seen): void {
            $this->travel(45)->seconds();
            $seen[] = $item;
        });

        $this->assertSame([1], $seen);
        $this->assertSame([1, 2], $items->takeUntilTimeout(ReportMaintenance::phaseDeadline())->all());
    }
}
