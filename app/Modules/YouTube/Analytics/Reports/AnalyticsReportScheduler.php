<?php

namespace App\Modules\YouTube\Analytics\Reports;

use App\Models\YouTubeAnalyticsReport;
use App\Models\YouTubeAnalyticsSchedule;
use App\Modules\YouTube\Analytics\Reports\Jobs\GenerateAnalyticsReport;
use App\Support\Reports\Scheduling\AnalyticsReportDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class AnalyticsReportScheduler
{
    public function __construct(
        private AnalyticsReportConfig $config,
        private AnalyticsReportPeriod $period,
        private AnalyticsReportGenerator $generator,
        private AnalyticsReportDispatcher $dispatcher,
    ) {}

    public function maintain(): int
    {
        $this->config->ensureQueue();
        YouTubeAnalyticsSchedule::query()->where('enabled', true)->where('next_run_at', '<=', now())
            ->select('id')->limit($this->config->integer('dispatch_batch'))->orderBy('next_run_at')->orderBy('id')->get()
            ->each(function (YouTubeAnalyticsSchedule $candidate): void {
                DB::transaction(function () use ($candidate): void {
                    $schedule = YouTubeAnalyticsSchedule::query()->lockForUpdate()->find($candidate->id);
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
        YouTubeAnalyticsReport::query()->where('status', YouTubeAnalyticsReport::COMPLETED)
            ->whereNull('completion_notified_at')->select('id')->orderBy('id')->limit($this->config->integer('dispatch_batch'))->get()
            ->each(fn ($report) => $this->generator->announce($report->id));

        return $dispatched;
    }

    /** @return list<int> IDs of newly created reports */
    public function createOccurrence(YouTubeAnalyticsSchedule $schedule, CarbonImmutable $scheduledFor, bool $manual = false): array
    {
        $reportIds = [];
        $range = $this->period->range($schedule, $scheduledFor);
        foreach ($schedule->channels as $channel) {
            $report = YouTubeAnalyticsReport::query()->firstOrCreate([
                'schedule_id' => $schedule->id, 'channel_input' => $channel, 'scheduled_for' => $scheduledFor,
            ], ['user_id' => $schedule->user_id, ...$range, 'status' => YouTubeAnalyticsReport::PENDING,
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
            YouTubeAnalyticsReport::class,
            $this->config,
            static fn (int $id, string $token) => new GenerateAnalyticsReport($id, $token),
            $this->generator->fail(...),
            $reportIds,
        );
    }
}
