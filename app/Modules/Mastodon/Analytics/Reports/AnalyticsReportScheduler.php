<?php

namespace App\Modules\Mastodon\Analytics\Reports;

use App\Models\MastodonAnalyticsReport;
use App\Models\MastodonAnalyticsSchedule;
use App\Modules\Mastodon\Analytics\Reports\Jobs\GenerateAnalyticsReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final readonly class AnalyticsReportScheduler
{
    public function __construct(
        private AnalyticsReportConfig $config,
        private AnalyticsReportPeriod $period,
        private AnalyticsReportGenerator $generator,
    ) {}

    public function maintain(): int
    {
        $this->config->ensureQueue();
        MastodonAnalyticsSchedule::query()->where('enabled', true)->where('next_run_at', '<=', now())
            ->select('id')->limit($this->config->integer('dispatch_batch'))->orderBy('next_run_at')->orderBy('id')->get()
            ->each(function (MastodonAnalyticsSchedule $candidate): void {
                DB::transaction(function () use ($candidate): void {
                    $schedule = MastodonAnalyticsSchedule::query()->lockForUpdate()->find($candidate->id);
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
        MastodonAnalyticsReport::query()->where('status', MastodonAnalyticsReport::COMPLETED)
            ->whereNull('completion_notified_at')->select('id')->orderBy('id')->limit($this->config->integer('dispatch_batch'))->get()
            ->each(fn ($report) => $this->generator->announce($report->id));

        return $dispatched;
    }

    /** @return list<int> IDs of newly created reports */
    public function createOccurrence(MastodonAnalyticsSchedule $schedule, CarbonImmutable $scheduledFor, bool $manual = false): array
    {
        $reportIds = [];
        $range = $this->period->range($schedule, $scheduledFor);
        foreach ($schedule->accounts as $account) {
            $report = MastodonAnalyticsReport::query()->firstOrCreate([
                'schedule_id' => $schedule->id, 'account_input' => $account, 'scheduled_for' => $scheduledFor,
            ], ['user_id' => $schedule->user_id, ...$range, 'status' => MastodonAnalyticsReport::PENDING,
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
        $this->config->ensureQueue();
        $query = MastodonAnalyticsReport::query()->whereIn('status', [MastodonAnalyticsReport::PENDING, MastodonAnalyticsReport::PROCESSING])
            ->availableForDispatch()->orderBy('id');
        if ($reportIds === null) {
            $query->limit($this->config->integer('dispatch_batch'));
        } else {
            $query->whereKey($reportIds);
        }
        $count = 0;
        foreach ($query->get() as $report) {
            // Keep queued jobs valid across long backlogs. Only a crashed processing worker is fenced.
            $token = $report->status === MastodonAnalyticsReport::PENDING && $report->lease_token !== null
                ? $report->lease_token : (string) Str::uuid();
            $claimed = MastodonAnalyticsReport::query()->whereKey($report->id)
                ->where('status', $report->status)->where('lease_token', $report->lease_token)
                ->availableForDispatch()
                ->update(['status' => MastodonAnalyticsReport::PENDING, 'lease_token' => $token,
                    'lease_until' => now()->addSeconds($this->config->integer('lease_seconds'))]);
            if (! $claimed) {
                continue;
            }
            if ($report->attempt_count >= $this->config->integer('max_attempts')) {
                $this->generator->fail($report->id, $token, 'attempts_exhausted');

                continue;
            }
            try {
                Bus::dispatch(new GenerateAnalyticsReport($report->id, $token));
                $count++;
            } catch (Throwable $exception) {
                // A queue outage does not spend a generation attempt or lose the occurrence.
                MastodonAnalyticsReport::query()->whereKey($report->id)->where('lease_token', $token)
                    ->where('status', MastodonAnalyticsReport::PENDING)
                    ->update(['lease_token' => $report->status === MastodonAnalyticsReport::PENDING ? $report->lease_token : null,
                        'lease_until' => null,
                        'available_at' => now()->addSeconds($this->config->integer('retry_seconds'))]);
                Log::warning('Mastodon analytics report queue unavailable.', ['exception_class' => $exception::class]);
            }
        }

        return $count;
    }
}
