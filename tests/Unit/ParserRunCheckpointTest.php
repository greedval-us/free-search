<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\ParserSupport\ParserRunCheckpoint;
use App\Modules\ParserSupport\ParserRunConfig;
use JsonException;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class ParserRunCheckpointTest extends TestCase
{
    private ParserRunCheckpoint $checkpoint;

    protected function setUp(): void
    {
        $this->checkpoint = new ParserRunCheckpoint(ParserRunConfig::fromArray([
            'limits' => ['max_checkpoint_bytes' => ParserRunConfig::MIN_CHECKPOINT_BYTES],
        ]));
    }

    public function test_a_worker_uses_the_persisted_state_after_a_concurrent_stop(): void
    {
        $expected = ['status' => 'running', 'query' => 'новости'];
        $bytes = ParserRunCheckpoint::encode($expected);
        $this->assertStringContainsString('новости', $bytes);
        $this->assertSame($expected, $this->checkpoint->restore($bytes, 'run', $expected));

        $stopped = ['status' => 'stopped', 'query' => 'новости'];
        $this->assertSame($stopped, $this->checkpoint->restore(ParserRunCheckpoint::encode($stopped), 'run', $expected));
    }

    public function test_only_the_result_is_deferred_above_the_byte_limit(): void
    {
        $run = ['status' => 'completed', 'data' => ['id' => 1], 'result' => ['text' => '']];
        $padding = ParserRunConfig::MIN_CHECKPOINT_BYTES - strlen(ParserRunCheckpoint::encode($run));
        $run['result']['text'] = str_repeat('a', $padding);
        $this->assertSame([$run, ParserRunCheckpoint::encode($run)], $this->checkpoint->prepare($run));

        $run['result']['text'] .= 'a';
        [$stored, $contents] = $this->checkpoint->prepare($run);
        $this->assertNull($stored['result']);
        $this->assertTrue($stored['resources']['deferredResult']);
        $this->assertSame($run['data'], $stored['data']);
        $this->assertSame($stored, $this->checkpoint->restore($contents, 'run'));
    }

    public function test_a_truncated_snapshot_does_not_fall_back_to_the_worker_state(): void
    {
        $this->expectException(JsonException::class);
        $this->checkpoint->restore('{"status":', 'run', ['status' => 'running']);
    }

    public function test_a_scalar_cannot_be_used_as_a_checkpoint(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->checkpoint->restore('null', 'run');
    }
}
