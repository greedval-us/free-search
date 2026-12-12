<?php

namespace Tests\Unit;

use App\Modules\ParserSupport\JsonRunStore;
use App\Modules\ParserSupport\ParserRunConfig;
use App\Modules\ParserSupport\ParserRunExecutionCoordinator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ParserRunStatusReadTest extends TestCase
{
    public static function checkpoints(): array
    {
        return [
            'running' => ['running'],
            'completed' => ['completed'],
            'missing' => [null],
        ];
    }

    #[DataProvider('checkpoints')]
    public function test_queue_poll_reads_a_fresh_or_terminal_checkpoint_only_once(?string $status): void
    {
        config()->set('osint.parser_runs.queue.enabled', true);
        app()->forgetInstance(ParserRunConfig::class);
        $run = $status === null ? null : ['status' => $status, 'updatedAt' => now()->toIso8601String()];
        $store = $this->createMock(JsonRunStore::class);
        $store->expects($this->once())->method('get')->with(1, 'run')->willReturn($run);
        $store->expects($this->never())->method('inspectLocked');

        $result = app(ParserRunExecutionCoordinator::class)->status(
            $store, 1, 'run', fn () => $this->fail('A queue poll must not advance the collector.'),
        );

        $this->assertSame($run, $result);
    }
}
