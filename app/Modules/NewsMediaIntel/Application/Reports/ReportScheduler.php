<?php

namespace App\Modules\NewsMediaIntel\Application\Reports;

use App\Models\NewsMediaReportSchedule;
use App\Models\NewsMediaScheduledReport;
use App\Modules\NewsMediaIntel\Application\Reports\Jobs\GenerateNewsMediaReport;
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
        NewsMediaReportSchedule::query()->where('enabled', true)->where('next_run_at', '<=', now())
            ->select('id')->limit($this->config->integer('dispatch_batch'))->orderBy('next_run_at')->orderBy('id')->get()
            ->lazy()->takeUntilTimeout(ReportMaintenance::phaseDeadline())
            ->each(function (NewsMediaReportSchedule $candidate): void {
                DB::transaction(function () use ($candidate): void {
                    $schedule = NewsMediaReportSchedule::query()->lockForUpdate()->find($candidate->id);
                    if ($schedule === null || ! $schedule->enabled) {
                        return;
                    }
                    if ($schedule->next_run_at->gt(now())) {
                        return;
                    }
                    // Search describes the sample available now. Coalesce missed runs into
                    // the latest due occurrence instead of fabricating historical samples.
                    [$scheduledFor, $nextRun] = $this->period->latestDue($schedule);
                    $this->createOccurrence($schedule, $scheduledFor);
                    $schedule->update(['next_run_at' => $nextRun]);
                });
            });

        $dispatched = $this->dispatch();
        NewsMediaScheduledReport::query()->where('status', NewsMediaScheduledReport::COMPLETED)
            ->whereNull('completion_notified_at')->select('id')->orderBy('id')->limit($this->config->integer('dispatch_batch'))->get()
            ->lazy()->takeUntilTimeout(ReportMaintenance::phaseDeadline())
            ->each(fn ($report) => $this->generator->announce($report->id));

        return $dispatched;
    }

    /** @return list<int> IDs of newly created reports */
    public function createOccurrence(NewsMediaReportSchedule $schedule, CarbonImmutable $scheduledFor, bool $manual = false): array
    {
        $reportIds = [];
        foreach ($schedule->queries as $query) {
            $report = NewsMediaScheduledReport::query()->firstOrCreate([
                'schedule_id' => $schedule->id, 'query' => $query, 'scheduled_for' => $scheduledFor,
            ], ['user_id' => $schedule->user_id, 'status' => NewsMediaScheduledReport::PENDING,
                'brand' => $schedule->brand, 'competitors' => $schedule->competitors,
                'domain' => $schedule->domain, 'search_options' => $schedule->search_options,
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
            NewsMediaScheduledReport::class,
            $this->config,
            static fn (int $id, string $token) => new GenerateNewsMediaReport($id, $token),
            $this->generator->fail(...),
            $reportIds,
        );
    }
}
