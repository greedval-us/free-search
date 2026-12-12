<?php

declare(strict_types=1);

namespace App\Modules\ParserSupport;

use App\Models\ParserRun;
use UnexpectedValueException;

final readonly class ParserRunCheckpoint
{
    public function __construct(private ParserRunConfig $config) {}

    /** @param array<string, mixed> $run */
    public static function encode(array $run): string
    {
        return json_encode($run, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>|null  $expected
     * @return array<string, mixed>
     */
    public function restore(string $contents, string $runId, ?array $expected = null): array
    {
        // A worker may reuse its reservation only when the persisted bytes still match.
        if ($expected !== null && $contents === self::encode($expected)) {
            return $expected;
        }

        $run = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($run)) {
            throw new UnexpectedValueException("Parser run [{$runId}] does not contain a JSON object.");
        }

        return $run;
    }

    /**
     * @param  array<string, mixed>  $run
     * @return array{array<string, mixed>, string}
     */
    public function prepare(array $run): array
    {
        $encoded = self::encode($run);
        if (strlen($encoded) <= $this->config->maxCheckpointBytes()
            || ! is_array($run['result'] ?? null) || ! is_array($run['data'] ?? null)
            || ! ParserRun::isDownloadableStatus($run['status'] ?? null)) {
            return [$run, $encoded];
        }

        // A stop or failure may arrive outside the normal collector budget check.
        $run['result'] = null;
        $run['resources']['deferredResult'] = true;

        return [$run, self::encode($run)];
    }
}
