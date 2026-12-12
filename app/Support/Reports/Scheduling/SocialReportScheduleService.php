<?php

namespace App\Support\Reports\Scheduling;

use App\Models\SocialAnalyticsSchedule;
use App\Models\User;
use App\Services\Access\Contracts\FeatureAccessServiceInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

abstract readonly class SocialReportScheduleService
{
    public function __construct(
        private AnalyticsReportPeriod $period,
        private SocialReportScheduler $scheduler,
        private FeatureAccessServiceInterface $access,
        private ReportScheduleLifecycle $lifecycle,
    ) {
        $this->config = $scheduler->config;
    }

    public SocialReportConfig $config;

    abstract protected function normalizeTarget(mixed $input): ?string;

    public function create(User $user, array $data): SocialAnalyticsSchedule
    {
        $this->config->ensureQueue();
        $model = $this->config::scheduleModel();
        $field = $model::targetsColumn();
        $targets = $this->targets($data[$field] ?? [], $field);
        $interval = (string) ($data['interval'] ?? '');
        $time = (string) ($data['send_time'] ?? '');
        $timezone = (string) ($data['timezone'] ?? $this->config->timezone());
        if (($reason = ReportScheduleRules::invalidReason($interval, $time, $timezone)) !== null) {
            throw $this->config::error($reason);
        }

        return DB::transaction(function () use ($model, $field, $user, $data, $targets, $interval, $time, $timezone): SocialAnalyticsSchedule {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->ensureAccess($locked);
            if ($model::query()->forUser($locked->id)->count() >= $this->config->integer('max_schedules')) {
                throw $this->config::error('schedule_limit');
            }

            return $model::query()->create([
                'user_id' => $locked->id, 'name' => $data['name'], $field => $targets,
                'interval' => $interval, 'send_time' => $time, 'timezone' => $timezone,
                'send_to_bot' => (bool) ($data['send_to_bot'] ?? false), 'enabled' => true,
                'next_run_at' => $this->period->firstRun($interval, $time, $timezone),
            ]);
        });
    }

    public function change(User $user, int $id, string $action): void
    {
        $this->lifecycle->change($user, $this->config::scheduleModel(), $id, $action,
            function (User $locked, SocialAnalyticsSchedule $schedule): void {
                $this->config->ensureQueue();
                $this->ensureAccess($locked);
                if (! $schedule->enabled) {
                    $schedule->update(['enabled' => true,
                        'next_run_at' => $this->period->firstRun($schedule->interval, $schedule->send_time, $schedule->timezone)]);
                }
            }, $this->config::error('invalid_action'));
    }

    public function runNow(User $user, int $id): void
    {
        $this->config->ensureQueue();
        DB::transaction(function () use ($user, $id): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->ensureAccess($locked);
            $model = $this->config::scheduleModel();
            $schedule = $model::query()->forUser($locked->id)->lockForUpdate()->findOrFail($id);
            $reportIds = $this->scheduler->createOccurrence($schedule, CarbonImmutable::now()->startOfSecond()->utc(), true);
            if ($reportIds !== []) {
                DB::afterCommit(fn () => $this->scheduler->dispatch($reportIds));
            }
        });
    }

    public function destroy(User $user, int $id): void
    {
        $this->lifecycle->destroy($user, $this->config::scheduleModel(), $id);
    }

    private function ensureAccess(User $user): void
    {
        if ($user->isBlocked() || ! $user->hasVerifiedEmail()) {
            throw $this->config::error('account_unavailable');
        }
        if (! $this->access->inspect($user, $this->config::moduleKey().'.analytics', false)->allowed) {
            throw $this->config::error('access_denied');
        }
    }

    private function targets(array $targets, string $field): array
    {
        $normalized = [];
        foreach ($targets as $target) {
            $username = $this->normalizeTarget($target);
            if ($username === null) {
                throw $this->config::error('invalid_'.$field);
            }
            $normalized[] = $username;
        }
        $normalized = array_values(array_unique($normalized));
        if ($normalized === [] || count($normalized) > $this->config->integer('max_'.$field)) {
            throw $this->config::error('invalid_'.$field);
        }

        return $normalized;
    }
}
