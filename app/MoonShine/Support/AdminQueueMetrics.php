<?php

declare(strict_types=1);

namespace App\MoonShine\Support;

use App\Models\FailedJob;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Factory;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class AdminQueueMetrics
{
    public function __construct(private Factory $queues) {}

    /** @return array<string, int|null> */
    public function snapshot(CarbonImmutable $now): array
    {
        $jobs = $this->jobs($now);
        $failures = $this->failures($now->subDay());

        return [
            'queue_jobs_total' => $jobs['total'] ?? null,
            'queue_jobs_ready' => $jobs['ready'] ?? null,
            'queue_jobs_in_progress' => $jobs['reserved'] ?? null,
            'failed_jobs_total' => $failures['total'] ?? null,
            'failed_jobs_24h' => $failures['recent'] ?? null,
        ];
    }

    /** @return array{total: int, ready: int, reserved: int}|null */
    private function jobs(CarbonImmutable $now): ?array
    {
        $counts = ['total' => 0, 'ready' => 0, 'reserved' => 0];
        $seen = [];

        try {
            foreach ($this->targets() as [$connection, $queue]) {
                $settings = config('queue.connections.'.$connection);
                $driver = $settings['driver'] ?? null;
                if ($driver === 'database') {
                    // A single table may serve several connections with different retry windows.
                    $database = $settings['connection'] ?? config('database.default');
                    $table = $settings['table'];
                    $key = "database:{$database}:{$table}";
                    if (isset($seen[$key])) {
                        continue;
                    }

                    $jobs = DB::connection($database)->table($table)
                        ->selectRaw('COUNT(*) AS total')
                        ->selectRaw('COUNT(CASE WHEN available_at <= ? AND (reserved_at IS NULL OR reserved_at = 0) THEN 1 END) AS ready', [$now->timestamp])
                        ->selectRaw('COUNT(CASE WHEN reserved_at > 0 THEN 1 END) AS in_progress')
                        ->first();
                    $counts['total'] += (int) $jobs->total;
                    $counts['ready'] += (int) $jobs->ready;
                    $counts['reserved'] += (int) $jobs->in_progress;
                } elseif (in_array($driver, ['redis', 'beanstalkd', 'sqs'], true)) {
                    $backend = $driver === 'redis' ? ($settings['connection'] ?? 'default') : $connection;
                    $key = "{$driver}:{$backend}:{$queue}";
                    if (isset($seen[$key])) {
                        continue;
                    }

                    $client = $this->queues->connection($connection);
                    $counts['total'] += $client->size($queue);
                    $counts['ready'] += $client->pendingSize($queue);
                    $counts['reserved'] += $client->reservedSize($queue);
                } else {
                    return null;
                }
                $seen[$key] = true;
            }
        } catch (Throwable) {
            // Partial counts could hide a backlog. Keep the rest of the dashboard available.
            return null;
        }

        return $counts;
    }

    /** @return iterable<array{string, string|null}> */
    private function targets(): iterable
    {
        $default = config('queue.default');
        yield [$default, config("queue.connections.{$default}.queue")];

        foreach (config('admin_panel.dashboard.queue_paths') as $path) {
            $queue = config($path);
            if (! ($queue['enabled'] ?? true) || ! config(str_replace('.queue', '.enabled', $path), true)) {
                continue;
            }

            yield [$queue['connection'] ?? $default, $queue['name']];
        }
    }

    /** @return array{total: int, recent: int}|null */
    private function failures(CarbonImmutable $since): ?array
    {
        if (! FailedJob::usesDatabase()) {
            return null;
        }

        try {
            $failed = FailedJob::query()->toBase()
                ->selectRaw('COUNT(*) AS total')
                ->selectRaw('COUNT(CASE WHEN failed_at >= ? THEN 1 END) AS failed_24h', [$since])
                ->first();
        } catch (Throwable) {
            return null;
        }

        return ['total' => (int) $failed->total, 'recent' => (int) $failed->failed_24h];
    }
}
