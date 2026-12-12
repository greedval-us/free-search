<?php

namespace App\Modules\ParserSupport;

use App\Modules\ParserSupport\Enums\ParserRunStatus;
use JsonException;
use UnexpectedValueException;

final readonly class ParserRunStepExecutor
{
    public function __construct(
        private ParserRunConfig $config,
        private ParserRunResourceBudget $resourceBudget,
        private ParserRunSourceRequestBudget $sourceBudget,
        private ParserRunTelemetry $telemetry,
        private ParserRunStateMachine $stateMachine,
    ) {}

    /**
     * @return array{array<string, mixed>|null, bool} Current checkpoint and whether this worker charged an attempt.
     */
    public function reserve(
        JsonRunStore $runStore,
        int $userId,
        string $runId,
        ?int $checkpointVersion,
        ?callable $snapshotBuilder,
    ): array {
        try {
            // Check eligibility and persist the charge from a single locked read.
            $charged = false;
            $before = $runStore->mutate($userId, $runId,
                function (array $state) use ($runStore, $runId, $checkpointVersion, $snapshotBuilder, &$charged): ?array {
                    if (($state['status'] ?? null) !== ParserRunStatus::Running->value) {
                        return $state;
                    }
                    if ($checkpointVersion !== null && (int) ($state['cursor']['checkpointVersion'] ?? 0) !== $checkpointVersion) {
                        return null;
                    }

                    $reason = $this->resourceBudget->exhaustionReason($state);
                    if ($reason !== null) {
                        $this->telemetry->record('Parser run resource budget exhausted.', $runStore->module(), $runId, $checkpointVersion, $reason,
                            ['step_attempts' => (int) ($state['resources']['stepAttempts'] ?? 0)],
                        );

                        return $this->resourceBudget->fail($state, $reason, $snapshotBuilder);
                    }

                    $now = now()->timestamp;
                    if ((int) ($state['cursor']['nextAdvanceAt'] ?? 0) > $now) {
                        return $state;
                    }
                    if ((int) ($state['cursor']['stepRetryUntil'] ?? PHP_INT_MAX) <= $now) {
                        return $this->stateMachine->advance($state, static fn (array $current): array => $current,
                            $now, $this->config->stepDelaySeconds(), $this->config->queueEnabled(), $snapshotBuilder, __('errors.api.service_unavailable'));
                    }

                    $charged = true;

                    return $this->resourceBudget->chargeAttempt($state);
                },
            );

            return [$before, $charged];
        } catch (JsonException|UnexpectedValueException $exception) {
            // Keep corrupt files unavailable as in get(), but surface errors writing a valid run.
            if ($runStore->get($userId, $runId) === null) {
                return [null, false];
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  callable(array<string, mixed>): array<string, mixed>  $advance
     * @return array<string, mixed>
     */
    public function collect(
        string $module,
        int $userId,
        string $runId,
        ?int $checkpointVersion,
        array $before,
        callable $advance,
        ?callable $snapshotBuilder,
    ): array {
        // External calls must not hold the writer lock needed by stop().
        $startedAt = hrtime(true);
        $outcome = 'step_error';
        try {
            try {
                $after = $this->sourceBudget->duringRun($module, $userId, $runId,
                    fn (): array => $this->stateMachine->advance(
                        $before,
                        $advance,
                        now()->timestamp,
                        $this->config->stepDelaySeconds(),
                        $this->config->queueEnabled(),
                        $snapshotBuilder,
                        __('errors.api.service_unavailable'),
                    ),
                );
                $after = $this->resourceBudget->constrainCheckpoint($before, $after, $snapshotBuilder);
            } catch (ParserRunSourceRequestBudgetExceeded) {
                $after = $this->resourceBudget->fail($before, 'source_requests', $snapshotBuilder);
            }
            $outcome = (string) ($after['resources']['exhausted'] ?? $after['status'] ?? 'unknown');

            return $after;
        } finally {
            $this->telemetry->record('Parser run step measured.', $module, $runId, $checkpointVersion, $outcome,
                ['duration_ms' => (int) ((hrtime(true) - $startedAt) / 1000000)],
            );
        }
    }
}
