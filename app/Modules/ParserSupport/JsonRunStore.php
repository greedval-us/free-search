<?php

namespace App\Modules\ParserSupport;

use App\Models\ParserRun;
use App\Modules\ParserSupport\Enums\ParserRunStatus;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use League\Flysystem\UnableToRetrieveMetadata;
use UnexpectedValueException;

abstract class JsonRunStore
{
    public const CONTAINER_TAG = 'parser-run.stores';

    protected const DISK = 'private';

    /** @var list<string> Only scalar identifiers used by the module's history presenter. */
    protected const HISTORY_FIELDS = [];

    private const INITIAL_PROGRESS = 1;

    private const INITIAL_ADVANCE_TIMESTAMP = 0;

    public function __construct(
        private readonly ParserRunMetadataSynchronizer $metadataSynchronizer,
        private readonly ParserRunFileStorage $files,
        private readonly ParserRunCheckpoint $checkpoint,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function create(int $userId, array $context): array
    {
        $runId = (string) Str::uuid();
        $now = now()->toIso8601String();

        $run = $this->initialState($userId, $runId, $context, $now);
        $this->write($userId, $runId, $run);

        return $run;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(int $userId, string $runId): ?array
    {
        if (! Str::isUuid($runId)) {
            return null;
        }

        $path = $this->runPath($userId, $runId);
        if (! $this->disk()->exists($path)) {
            return null;
        }

        $raw = $this->disk()->get($path);
        if (! is_string($raw)) {
            return null;
        }

        try {
            return $this->checkpoint->restore($raw, $runId);
        } catch (JsonException|UnexpectedValueException $exception) {
            Log::warning('Unable to decode parser run JSON.', [
                'module' => $this->moduleKey(),
                'user_id' => $userId,
                'run_id' => $runId,
                'exception' => $exception::class,
            ]);

            return null;
        }
    }

    /** @return array<string, mixed>|null */
    public function historyPayload(ParserRun $metadata): ?array
    {
        if (! Str::isUuid($metadata->run_id) || $metadata->module !== $this->moduleKey()) {
            return null;
        }

        try {
            $summary = $metadata->historySummary();
        } catch (DecryptException) {
            // The checkpoint remains readable after rotating away an old application key.
            $summary = null;
        }
        if (! is_array($summary)) {
            return $this->get($metadata->user_id, $metadata->run_id);
        }

        if ($summary['hasResult'] ?? false) {
            try {
                $path = $this->runPath($metadata->user_id, $metadata->run_id);
                $summary['hasResult'] = $this->disk()->size($path) === $metadata->file_size_bytes;
            } catch (UnableToRetrieveMetadata) {
                // Cleanup can remove the file between the history query and this check.
                $summary['hasResult'] = false;
            }
        }

        return $summary;
    }

    /**
     * @param  callable(array<string, mixed>): (array<string, mixed>|null)  $callback  Null skips a stale job without touching the checkpoint.
     * @param  array<string, mixed>|null  $expected  State already held by the worker.
     * @return array<string, mixed>|null
     */
    public function mutate(
        int $userId, string $runId, callable $callback, bool $waitForLock = true, ?array $expected = null,
    ): ?array {
        if (! Str::isUuid($runId)) {
            return null;
        }

        $relativePath = $this->runPath($userId, $runId);
        $path = $this->disk()->path($relativePath);

        return $this->files->withExclusiveLock($path, function () use ($userId, $runId, $relativePath, $path, $callback, $expected): ?array {
            if (! is_file($path)) {
                return null;
            }
            // A late worker must not renew an expired run before cleanup can remove it.
            if (ParserRun::query()->where('run_id', $runId)->expired()->exists()) {
                return null;
            }

            $run = $this->checkpoint->restore($this->disk()->get($relativePath) ?? '', $runId, $expected);
            $before = $run;
            $run = $callback($run);
            if ($run === null) {
                return null;
            }
            if ($run === $before) {
                // A previous file commit may have succeeded before metadata synchronization failed.
                $this->syncMetadata($userId, $runId, $run, $relativePath);

                return $run;
            }
            $run['updatedAt'] = now()->toIso8601String();

            [$run, $encoded] = $this->checkpoint->prepare($run);
            $this->files->replace($path, $encoded);
            // Keep file and metadata writes ordered under the same exclusive lock.
            $this->syncMetadata($userId, $runId, $run, $relativePath);

            return $run;
        }, $waitForLock);
    }

    /**
     * @template T
     *
     * @param  callable(array<string, mixed>|null): T  $callback
     * @return T
     */
    public function inspectLocked(int $userId, string $runId, callable $callback, bool $waitForLock = true): mixed
    {
        return $this->files->withExclusiveLock($this->disk()->path($this->runPath($userId, $runId)),
            fn () => $callback($this->get($userId, $runId)),
            $waitForLock,
        );
    }

    /**
     * @param  array<string, mixed>  $run
     */
    public function write(int $userId, string $runId, array $run): void
    {
        $path = $this->runPath($userId, $runId);
        $absolutePath = $this->disk()->path($path);
        $this->files->withExclusiveLock($absolutePath, function () use ($userId, $runId, $path, $absolutePath, $run): void {
            $this->files->replace($absolutePath, ParserRunCheckpoint::encode($run));
            $this->syncMetadata($userId, $runId, $run, $path);
        });
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    abstract protected function initialState(int $userId, string $runId, array $context, string $now): array;

    abstract protected function moduleKey(): string;

    final public function module(): string
    {
        return $this->moduleKey();
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $cursor
     * @param  array<string, int>  $stats
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    final protected function buildInitialState(
        int $userId,
        string $runId,
        string $now,
        string $stage,
        array $context,
        array $cursor,
        array $stats,
        array $data,
    ): array {
        return [
            'runId' => $runId,
            'userId' => $userId,
            'status' => ParserRunStatus::Running->value,
            'stage' => $stage,
            'progress' => self::INITIAL_PROGRESS,
            'error' => null,
            'createdAt' => $now,
            'updatedAt' => $now,
            'context' => $context,
            'cursor' => [
                'nextAdvanceAt' => self::INITIAL_ADVANCE_TIMESTAMP,
                'stepRetryUntil' => now()->timestamp + ParserRunConfig::STEP_RETRY_WINDOW_SECONDS,
                'checkpointVersion' => 0,
                ...$cursor,
            ],
            'stats' => $stats,
            'data' => $data,
            'result' => null,
        ];
    }

    final protected function runPath(int $userId, string $runId): string
    {
        if (! Str::isUuid($runId)) {
            throw new InvalidArgumentException('Parser run ID must be a UUID.');
        }

        return sprintf('%s-parser-runs/%d/%s.json', $this->moduleKey(), $userId, $runId);
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function syncMetadata(int $userId, string $runId, array $run, ?string $path = null): void
    {
        $normalizedRun = $run;
        $normalizedRun['runId'] ??= $runId;

        $this->metadataSynchronizer->sync(
            $this->moduleKey(),
            $userId,
            static::DISK,
            $path ?? $this->runPath($userId, $runId),
            $normalizedRun,
            static::HISTORY_FIELDS,
        );
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk(static::DISK);
    }
}
