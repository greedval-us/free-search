<?php

namespace App\Modules\SiteIntel\Application\Reports;

use App\Models\SiteIntelReportSchedule;
use App\Models\SiteIntelScheduledReport;
use App\Modules\SiteIntel\Application\Reports\Jobs\GenerateSiteIntelReport;
use App\Support\Reports\Scheduling\AnalyticsReportDispatcher;
use App\Support\Reports\Scheduling\ReportMaintenance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class ReportScheduler
{
    public function __construct(
        private ReportConfig $config,
        private ReportPeriod $period,
        private ReportGenerator $generator,
        private AnalyticsReportDispatcher $dispatcher,
    ) {}

    public function maintain(): int
    {
        $this->config->ensureQueue();
        SiteIntelReportSchedule::query()->where('enabled', true)->where('next_run_at', '<=', now())
            ->select('id')->limit($this->config->integer('dispatch_batch'))->orderBy('next_run_at')->orderBy('id')->get()
            ->lazy()->takeUntilTimeout(ReportMaintenance::phaseDeadline())
            ->each(function (SiteIntelReportSchedule $candidate): void {
                DB::transaction(function () use ($candidate): void {
                    $schedule = SiteIntelReportSchedule::query()->lockForUpdate()->find($candidate->id);
                    if ($schedule === null || ! $schedule->enabled) {
                        return;
                    }
                    if ($schedule->next_run_at->gt(now())) {
                        return;
                    }
                    // A site check describes its current state. Coalesce missed checks into
                    // the latest due occurrence instead of fabricating past snapshots.
                    [$scheduledFor, $nextRun] = $this->period->latestDue($schedule);
                    $this->createOccurrence($schedule, $scheduledFor);
                    $schedule->update(['next_run_at' => $nextRun]);
                });
            });

        $dispatched = $this->dispatch();
        SiteIntelScheduledReport::query()->where('status', SiteIntelScheduledReport::COMPLETED)
            ->whereNull('completion_notified_at')->select('id')->orderBy('id')->limit($this->config->integer('dispatch_batch'))->get()
            ->lazy()->takeUntilTimeout(ReportMaintenance::phaseDeadline())
            ->each(fn ($report) => $this->generator->announce($report->id));

        return $dispatched;
    }

    /** @return list<int> IDs of newly created reports */
    public function createOccurrence(SiteIntelReportSchedule $schedule, CarbonImmutable $scheduledFor, bool $manual = false): array
    {
        $reportIds = [];
        $range = $this->period->range($schedule, $scheduledFor);
        foreach ($schedule->targets as $target) {
            $report = SiteIntelScheduledReport::query()->firstOrCreate([
                'schedule_id' => $schedule->id, 'target_url' => $target, 'scheduled_for' => $scheduledFor,
            ], ['user_id' => $schedule->user_id, ...$range, 'status' => SiteIntelScheduledReport::PENDING,
                'report_type' => $schedule->report_type, 'crawl_limit' => $schedule->crawl_limit,
                'platform_type' => $schedule->platform_type,
                'is_manual' => $manual, 'available_at' => now()]);
            if ($report->wasRecentlyCreated) {
                $reportIds[] = $report->id;
            }
        }

        return $reportIds;
    }

    /** @param  list<int>|null  $reportIds  Null selects the next scheduled batch. */
    public function dispatch(?array $reportIds = null): int
    {
        return $this->dispatcher->dispatch(
            SiteIntelScheduledReport::class,
            $this->config,
            static fn (int $id, string $token) => new GenerateSiteIntelReport($id, $token),
            $this->generator->fail(...),
            $reportIds,
        );
    }
}
