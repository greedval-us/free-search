<?php

namespace App\Modules\ParserSupport;

use App\Models\ParserRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

final class ParserRunMetadataSynchronizer
{
    public function __construct(
        private readonly ParserRunConfig $config,
        private readonly ParserRunGuard $runGuard,
    ) {}

    /**
     * @param  array<string, mixed>  $run
     * @param  list<string>  $historyFields
     */
    public function sync(string $module, int $userId, string $disk, string $path, array $run, array $historyFields = []): void
    {
        $status = ParserRun::normalizeStatus($run['status'] ?? null);
        $startedAt = $this->timestamp($run['createdAt'] ?? null);
        $lastActivityAt = $this->timestamp($run['updatedAt'] ?? null) ?? $startedAt ?? now();

        ParserRun::query()->updateOrCreate(
            ['run_id' => (string) ($run['runId'] ?? '')],
            [
                'user_id' => $userId,
                'module' => $module,
                'status' => $status,
                'stage' => $this->stringOrNull($run['stage'] ?? null),
                'progress' => ParserRun::normalizeProgress($run['progress'] ?? null),
                'error' => $this->stringOrNull($run['error'] ?? null),
                'file_disk' => $disk,
                'file_path' => $path,
                'file_size_bytes' => $this->fileSize($disk, $path),
                'history_summary' => $historyFields === [] ? null : $this->historySummary($run, $historyFields),
                'started_at' => $startedAt,
                'last_activity_at' => $lastActivityAt,
                'finished_at' => $this->finishedAt($status, $lastActivityAt),
                'expires_at' => $lastActivityAt->copy()->addDays($this->config->retentionDays()),
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $run
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function historySummary(array $run, array $fields): array
    {
        $allowed = array_flip($fields);
        $stats = [];
        foreach ((array) ($run['stats'] ?? []) as $key => $count) {
            if (str_starts_with((string) $key, 'processed') && is_numeric($count)) {
                $stats[$key] = (int) $count;
            }
        }

        return [
            'context' => array_filter(array_intersect_key((array) ($run['context'] ?? []), $allowed), 'is_string'),
            'result' => array_filter(array_intersect_key((array) ($run['result'] ?? []), $allowed), 'is_string'),
            'stats' => $stats,
            'hasResult' => is_array($run['result'] ?? null) || $this->runGuard->hasDeferredResult($run),
        ];
    }

    private function finishedAt(string $status, CarbonImmutable $fallback): ?CarbonImmutable
    {
        return ParserRun::isTerminalStatus($status) ? $fallback : null;
    }

    private function fileSize(string $disk, string $path): ?int
    {
        $storage = Storage::disk($disk);

        if (! $storage->exists($path)) {
            return null;
        }

        return $storage->size($path);
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value);
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
