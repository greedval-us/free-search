<?php

namespace App\Support\Reports\Scheduling;

use App\Models\SocialAnalyticsSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

abstract readonly class SocialReportScheduler
{
    /** @param class-string<ShouldQueue> $job */
    public function __construct(
        public SocialReportConfig $config,
        private AnalyticsReportPeriod $period,
        private SocialReportWorker $generator,
        private AnalyticsReportDispatcher $dispatcher,
        private string $job,
    ) {}

    public function maintain(): int
    {
        $this->config->ensureQueue();
        $model = $this->config::scheduleModel();
        $reports = $model::reportModel();
        $model::query()->where('enabled', true)->where('next_run_at', '<=', now())
            ->select('id')->limit($this->config->integer('dispatch_batch'))->orderBy('next_run_at')->orderBy('id')->get()
            ->lazy()->takeUntilTimeout(ReportMaintenance::phaseDeadline())
            ->each(function (SocialAnalyticsSchedule $candidate) use ($model): void {
                DB::transaction(function () use ($candidate, $model): void {
                    $schedule = $model::query()->lockForUpdate()->find($candidate->id);
                    if ($schedule === null || ! $schedule->enabled) {
                        return;
                    }
                    $count = 0;
                    while ($schedule->next_run_at->lte(now()) && $count++ < $this->config->integer('catchup_per_schedule')) {
                        $scheduledFor = $schedule->next_run_at;
                        $this->createOccurrence($schedule, $scheduledFor);
                        // Both the immutable occurrence and advancement commit together.
                        $schedule->update(['next_run_at' => $this->period->nextRun($schedule, $scheduledFor)]);
                    }
                });
            });

        $dispatched = $this->dispatch();
        $reports::query()->where('status', $reports::COMPLETED)
            ->whereNull('completion_notified_at')->select('id')->orderBy('id')->limit($this->config->integer('dispatch_batch'))->get()
            ->lazy()->takeUntilTimeout(ReportMaintenance::phaseDeadline())
            ->each(fn ($report) => $this->generator->announce($report->id));

        return $dispatched;
    }

    /** @return list<int> IDs of newly created reports */
    public function createOccurrence(SocialAnalyticsSchedule $schedule, CarbonImmutable $scheduledFor, bool $manual = false): array
    {
        $model = $this->config::scheduleModel();
        if (! $schedule instanceof $model) {
            throw new InvalidArgumentException('The schedule belongs to another report module.');
        }

        $reports = $schedule::reportModel();
        $column = (new $reports)->targetColumn();
        $reportIds = [];
        $range = $this->period->range($schedule, $scheduledFor);
        foreach ($schedule->getAttribute($schedule::targetsColumn()) as $target) {
            $report = $reports::query()->firstOrCreate([
                'schedule_id' => $schedule->id, $column => $target, 'scheduled_for' => $scheduledFor,
            ], ['user_id' => $schedule->user_id, ...$range, 'status' => $reports::PENDING,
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
        $model = $this->config::scheduleModel();
        $job = $this->job;

        return $this->dispatcher->dispatch(
            $model::reportModel(),
            $this->config,
            static fn (int $id, string $token) => new $job($id, $token),
            $this->generator->fail(...),
            $reportIds,
        );
    }
}
