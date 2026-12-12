<?php

namespace App\Support\Reports\Scheduling;

use App\Models\ScheduledReport;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Throwable;

/** @template TReport of ScheduledReport */
abstract readonly class ScheduledReportGenerator
{
    /**
     * @param  class-string<TReport>  $model
     * @param  class-string  $completionEvent
     */
    protected function __construct(
        private AnalyticsReportQueueConfig $config,
        private string $model,
        private string $lockPrefix,
        private string $completionEvent,
    ) {}

    /**
     * @param  TReport  $report
     * @return array<string, mixed>
     */
    abstract protected function build(ScheduledReport $report): array;

    abstract protected function terminalReason(Throwable $exception): ?string;

    /** @param  TReport  $report */
    protected function accessFailure(ScheduledReport $report, bool $charge): ?string
    {
        return null;
    }

    /** @param  TReport  $report */
    protected function refund(ScheduledReport $report): void {}

    final public function generate(int $reportId, string $token): void
    {
        $lock = Cache::lock($this->lockPrefix.$reportId, $this->config->integer('lease_seconds'));
        if (! $lock->get()) {
            return;
        }

        try {
            $report = $this->prepare($reportId, $token);
            if ($report === null) {
                return;
            }

            // External work must run outside the reservation and completion transactions.
            $result = $this->build($report);
            if ($this->complete($reportId, $token, $result)) {
                $this->announce($reportId);
            }
        } catch (Throwable $exception) {
            Log::warning('Scheduled report generation failed.', [
                'report_model' => $this->model, 'report_id' => $reportId, 'exception_class' => $exception::class,
            ]);
            $reason = $this->terminalReason($exception);
            if ($reason !== null) {
                $this->fail($reportId, $token, $reason);
            } else {
                $this->retry($reportId, $token);
            }
        } finally {
            $lock->release();
        }
    }

    final public function announce(int $reportId): void
    {
        $model = $this->model;
        try {
            if (! $model::query()->whereKey($reportId)->where('status', ScheduledReport::COMPLETED)
                ->whereNull('completion_notified_at')->exists()) {
                return;
            }
            $event = $this->completionEvent;
            Event::dispatch(new $event($reportId));
            $model::query()->whereKey($reportId)->update(['completion_notified_at' => now()]);
        } catch (Throwable $exception) {
            // Only the notification is replayed. Listeners deduplicate by report ID.
            Log::warning('Scheduled report completion notification failed.', [
                'report_model' => $model, 'report_id' => $reportId, 'exception_class' => $exception::class,
            ]);
        }
    }

    final public function fail(int $reportId, string $token, string $reason): void
    {
        DB::transaction(function () use ($reportId, $token, $reason): void {
            $report = $this->lockActiveReport($reportId, $token);
            if ($report !== null) {
                $this->failLocked($report, $reason);
            }
        });
    }

    /** @return TReport|null */
    private function prepare(int $reportId, string $token): ?ScheduledReport
    {
        return DB::transaction(function () use ($reportId, $token): ?ScheduledReport {
            $model = $this->model;
            $ownerId = $model::query()->whereKey($reportId)->value('user_id');
            if ($ownerId === null) {
                return null;
            }

            // Lock the owner before the report, as in schedule management.
            $owner = User::query()->lockForUpdate()->find($ownerId);
            $report = $this->lockActiveReport($reportId, $token);
            if ($report === null || $report->status !== ScheduledReport::PENDING) {
                return null;
            }
            if ($report->attempt_count >= $this->config->integer('max_attempts')) {
                $this->failLocked($report, 'attempts_exhausted');

                return null;
            }

            $report->setRelation('user', $owner?->id === $report->user_id ? $owner : null);
            $reason = $this->unavailableReason($report, charge: true);
            if ($reason !== null) {
                $this->failLocked($report, $reason);

                return null;
            }

            $report->status = ScheduledReport::PROCESSING;
            $report->attempt_count++;
            $report->lease_until = now()->addSeconds($this->config->integer('lease_seconds'));
            $report->save();

            return $report;
        });
    }

    /** @param  array<string, mixed>  $result */
    private function complete(int $reportId, string $token, array $result): bool
    {
        return DB::transaction(function () use ($reportId, $token, $result): bool {
            $report = $this->lockActiveReport($reportId, $token);
            if ($report === null || $report->status !== ScheduledReport::PROCESSING) {
                return false;
            }

            // The account, subscription or schedule may have changed during collection.
            $reason = $this->unavailableReason($report, charge: false);
            if ($reason !== null) {
                $this->failLocked($report, $reason);

                return false;
            }

            $report->update([
                'status' => ScheduledReport::COMPLETED, 'data' => $result, 'completed_at' => now(),
                'error_code' => null, 'lease_token' => null, 'lease_until' => null,
            ]);

            return true;
        });
    }

    /** @param  TReport  $report */
    private function unavailableReason(ScheduledReport $report, bool $charge): ?string
    {
        $user = $report->user;
        if ($user === null || $user->isBlocked() || ! $user->hasVerifiedEmail()) {
            return 'account_unavailable';
        }
        $schedule = $report->schedule;
        if ($schedule === null || $schedule->user_id !== $report->user_id || $schedule->trashed()
            || (! $schedule->enabled && ! $report->is_manual)) {
            return 'disabled';
        }

        return $this->accessFailure($report, $charge);
    }

    private function retry(int $reportId, string $token): void
    {
        DB::transaction(function () use ($reportId, $token): void {
            $report = $this->lockActiveReport($reportId, $token);
            if ($report === null) {
                return;
            }

            // A rolled-back preparation left the row pending. Processing already counted this attempt.
            if ($report->status === ScheduledReport::PENDING) {
                $report->attempt_count++;
            }
            if ($report->attempt_count >= $this->config->integer('max_attempts')) {
                $this->failLocked($report, 'generation_failed');

                return;
            }
            $report->update([
                'status' => ScheduledReport::PENDING, 'error_code' => 'generation_failed',
                'available_at' => now()->addSeconds($this->config->integer('retry_seconds') * $report->attempt_count),
                'lease_token' => null, 'lease_until' => null,
            ]);
        });
    }

    /** @return TReport|null */
    private function lockActiveReport(int $reportId, string $token): ?ScheduledReport
    {
        $model = $this->model;

        return $model::query()->where('lease_token', $token)
            ->whereIn('status', [ScheduledReport::PENDING, ScheduledReport::PROCESSING])
            ->lockForUpdate()->find($reportId);
    }

    /** @param  TReport  $report */
    private function failLocked(ScheduledReport $report, string $reason): void
    {
        $this->refund($report);
        $report->update([
            'status' => ScheduledReport::FAILED, 'error_code' => $reason,
            'lease_token' => null, 'lease_until' => null,
        ]);
    }
}
