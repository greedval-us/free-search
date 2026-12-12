<?php

namespace App\Support\Reports\Scheduling;

use App\Models\ScheduledReport;
use Closure;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class AnalyticsReportDispatcher
{
    /**
     * @param  class-string<ScheduledReport>  $model
     * @param  Closure(int, string): ShouldQueue  $makeJob
     * @param  Closure(int, string, string): void  $fail
     * @param  list<int>|null  $reportIds  Null selects the next scheduled batch.
     */
    public function dispatch(
        string $model,
        AnalyticsReportQueueConfig $config,
        Closure $makeJob,
        Closure $fail,
        ?array $reportIds,
    ): int {
        $config->ensureQueue();
        $query = $model::query()->whereIn('status', [$model::PENDING, $model::PROCESSING])
            ->availableForDispatch()->orderBy('id');
        if ($reportIds === null) {
            $query->limit($config->integer('dispatch_batch'));
        } else {
            $query->whereKey($reportIds);
        }

        $reports = $query->get(['id', 'status', 'attempt_count', 'lease_token'])->lazy();
        if ($reportIds === null) {
            $reports = $reports->takeUntilTimeout(ReportMaintenance::phaseDeadline());
        }

        $count = 0;
        foreach ($reports as $report) {
            // Preserve a queued job across long backlogs. Fence a crashed processing worker with a new token.
            $pendingToken = $report->status === $model::PENDING ? $report->lease_token : null;
            $token = $pendingToken ?? (string) Str::uuid();
            $claimed = $model::query()->whereKey($report->id)
                ->where('status', $report->status)->where('lease_token', $report->lease_token)
                ->availableForDispatch()
                ->update(['status' => $model::PENDING, 'lease_token' => $token,
                    'lease_until' => now()->addSeconds($config->integer('lease_seconds'))]);
            if (! $claimed) {
                continue;
            }
            if ($report->attempt_count >= $config->integer('max_attempts')) {
                $fail($report->id, $token, 'attempts_exhausted');

                continue;
            }
            try {
                Bus::dispatch($makeJob($report->id, $token));
                $count++;
            } catch (Throwable $exception) {
                // A queue outage must not consume a generation attempt or invalidate an existing queued job.
                $model::query()->whereKey($report->id)->where('lease_token', $token)
                    ->where('status', $model::PENDING)
                    ->update(['lease_token' => $pendingToken, 'lease_until' => null,
                        'available_at' => now()->addSeconds($config->integer('retry_seconds'))]);
                Log::warning('Analytics report queue unavailable.', [
                    'report_model' => $model, 'report_id' => $report->id, 'exception_class' => $exception::class,
                ]);
            }
        }

        return $count;
    }
}
