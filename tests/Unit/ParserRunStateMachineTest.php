<?php

namespace Tests\Unit;

use App\Modules\ParserSupport\ParserRunProgress;
use App\Modules\ParserSupport\ParserRunStateMachine;
use PHPUnit\Framework\TestCase;

final class ParserRunStateMachineTest extends TestCase
{
    public function test_progress_remains_monotonic_through_the_final_collecting_stage(): void
    {
        foreach ([70, 75] as $start) {
            $previous = $start;
            foreach (range(0, 100) as $processed) {
                $progress = ParserRunProgress::towardsFinishing($start, $processed, 100);
                self::assertGreaterThanOrEqual($previous, $progress);
                self::assertLessThanOrEqual(95, $progress);
                $previous = $progress;
            }
            self::assertSame(95, $previous);
            self::assertSame(95, ParserRunProgress::towardsFinishing($start, 0, 0));
        }
    }

    public function test_progress_of_an_old_checkpoint_cannot_drop_on_the_finishing_step(): void
    {
        $state = (new ParserRunStateMachine)->advance(
            ['status' => 'running', 'stage' => 'comments', 'progress' => 98],
            static fn (array $state): array => [...$state, 'stage' => 'finishing', 'progress' => 95],
            900,
        );

        self::assertSame(98, $state['progress']);
        self::assertSame(1, $state['cursor']['checkpointVersion']);
    }

    public function test_stop_transitions_running_run_to_stopped_and_builds_snapshot(): void
    {
        $stateMachine = new ParserRunStateMachine;
        $snapshot = ['items' => [1, 2, 3]];

        $state = $stateMachine->stop([
            'status' => 'running',
            'stage' => 'messages',
            'error' => null,
        ], fn (array $current): array => $snapshot + ['stage' => $current['stage']]);

        self::assertSame('stopped', $state['status']);
        self::assertSame('stopped', $state['stage']);
        self::assertNull($state['error']);
        self::assertSame($snapshot + ['stage' => 'messages'], $state['result']);
    }

    public function test_stop_does_not_overwrite_failed_state_or_clear_error(): void
    {
        $stateMachine = new ParserRunStateMachine;

        $state = $stateMachine->stop([
            'status' => 'failed',
            'stage' => 'failed',
            'error' => 'Upstream API rate limited the request.',
        ], fn (): array => ['shouldNot' => 'run']);

        self::assertSame('failed', $state['status']);
        self::assertSame('failed', $state['stage']);
        self::assertSame(
            'Upstream API rate limited the request.',
            $state['error']
        );
        self::assertArrayNotHasKey('result', $state);
    }
}
