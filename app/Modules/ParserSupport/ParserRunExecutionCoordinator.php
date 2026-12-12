<?php

namespace App\Modules\ParserSupport;

use App\Exceptions\FeatureAccessDeniedException;
use App\Models\User;
use App\Modules\ParserSupport\Contracts\ParserRunJobDispatcherInterface;
use App\Modules\ParserSupport\Enums\ParserRunStatus;
use App\Services\Access\Contracts\FeatureAccessServiceInterface;
use Throwable;

final readonly class ParserRunExecutionCoordinator
{
    private const START_LOCK_WAIT_SECONDS = 5;

    public function __construct(
        private ParserRunConfig $config,
        private ParserRunRecovery $recovery,
        private ParserRunStepExecutor $steps,
        private ParserRunJobDispatcherInterface $jobDispatcher,
        private ParserRunStateMachine $stateMachine,
        private ParserRunLifecycleManager $lifecycleManager,
        private ParserRunHistoryRepository $historyRepository,
        private FeatureAccessServiceInterface $featureAccess,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function start(JsonRunStore $runStore, string $module, int $userId, array $context, ?callable $snapshotBuilder = null): array
    {
        return ParserRunLocks::start($module, $userId)->block(
            self::START_LOCK_WAIT_SECONDS,
            function () use ($runStore, $module, $userId, $context, $snapshotBuilder): array {
                $activeRun = $this->historyRepository->activeForUser($userId, $module);
                if ($activeRun !== null) {
                    $storedRun = $runStore->get($userId, $activeRun->run_id);
                    if ($this->shouldContinue($storedRun)) {
                        return $this->recovery->refreshIfStale($runStore, $userId, $activeRun->run_id, $storedRun, $snapshotBuilder) ?? $storedRun;
                    }
                }

                $user = User::query()->findOrFail($userId);
                $resource = $module.'.parser';
                $decision = $this->featureAccess->consumeResource($user, $resource);
                if (! $decision->allowed) {
                    throw new FeatureAccessDeniedException($decision);
                }

                try {
                    $run = $runStore->create($userId, $context);
                    $this->jobDispatcher->dispatch($module, $userId, (string) $run['runId']);

                    return $run;
                } catch (Throwable $exception) {
                    try {
                        if (isset($run)) {
                            $this->fail($runStore, $userId, (string) $run['runId'], __('errors.api.service_unavailable'));
                        }
                    } finally {
                        $this->featureAccess->refund($user, $decision->receipt?->id);
                    }

                    throw $exception;
                }
            },
        );
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $advance
     * @return array<string, mixed>|null
     */
    public function status(
        JsonRunStore $runStore,
        int $userId,
        string $runId,
        callable $advance,
        ?callable $snapshotBuilder = null,
    ): ?array {
        if ($this->config->queueEnabled()) {
            return $this->recovery->refreshIfStale(
                $runStore, $userId, $runId, $runStore->get($userId, $runId), $snapshotBuilder,
            );
        }

        return $this->advance($runStore, $userId, $runId, $advance, $snapshotBuilder);
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $advance
     * @return array<string, mixed>|null
     */
    public function advance(
        JsonRunStore $runStore,
        int $userId,
        string $runId,
        callable $advance,
        ?callable $snapshotBuilder = null,
        ?int $checkpointVersion = null,
    ): ?array {
        $lock = ParserRunLocks::advance($runStore->module(), $userId, $runId);
        if (! $lock->get()) {
            $current = $runStore->get($userId, $runId);
            if ($checkpointVersion !== null && $this->shouldContinue($current)
                && (int) ($current['cursor']['checkpointVersion'] ?? 0) !== $checkpointVersion) {
                return null;
            }

            return $current;
        }

        try {
            [$before, $charged] = $this->steps->reserve($runStore, $userId, $runId, $checkpointVersion, $snapshotBuilder);
            if (! $charged || $before === null) {
                return $before;
            }

            $after = $this->steps->collect($runStore->module(), $userId, $runId, $checkpointVersion, $before, $advance, $snapshotBuilder);
            if ($before === $after) {
                return $runStore->get($userId, $runId);
            }

            return $runStore->mutate(
                $userId,
                $runId,
                // A stop or a newer checkpoint wins over this in-flight step.
                static fn (array $current): array => $current === $before ? $after : $current,
                expected: $before,
            );
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $snapshotBuilder
     * @return array<string, mixed>|null
     */
    public function stop(
        JsonRunStore $runStore,
        int $userId,
        string $runId,
        callable $snapshotBuilder,
    ): ?array {
        return $runStore->mutate(
            $userId,
            $runId,
            fn (array $state): array => $this->stateMachine->stop($state, $snapshotBuilder),
        );
    }

    public function shouldContinue(?array $run): bool
    {
        return ($run['status'] ?? null) === ParserRunStatus::Running->value;
    }

    public function fail(JsonRunStore $runStore, int $userId, string $runId, string $message, ?callable $snapshotBuilder = null, ?int $checkpointVersion = null, bool $waitForLock = true): void
    {
        $runStore->mutate(
            $userId,
            $runId,
            function (array $state) use ($message, $snapshotBuilder, $checkpointVersion): array {
                if (! $this->shouldContinue($state)) {
                    return $state;
                }
                if ($checkpointVersion !== null && (int) ($state['cursor']['checkpointVersion'] ?? 0) !== $checkpointVersion) {
                    return $state;
                }
                if ($snapshotBuilder !== null) {
                    $state['result'] = $snapshotBuilder($state);
                }

                return $this->lifecycleManager->markFailed($state, $message);
            },
            $waitForLock,
        );
    }

    public function nextStepDelaySeconds(): int
    {
        return $this->config->stepDelaySeconds();
    }
}
