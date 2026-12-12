<?php

namespace App\Services\Dashboard;

use App\Models\RequestLog;
use App\Models\User;
use App\Models\UserSavedQuery;
use App\Services\Dashboard\Contracts\SavedQueryServiceInterface;
use App\Support\Activity\RequestLogRunUrlBuilder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

class SavedQueryService implements SavedQueryServiceInterface
{
    public function __construct(
        private readonly RequestLogRunUrlBuilder $runUrlBuilder,
    ) {}

    /**
     * @throws ModelNotFoundException
     */
    public function saveFromRequestLog(User $user, int $requestLogId): void
    {
        $log = RequestLog::query()
            ->whereBelongsTo($user)
            ->findOrFail($requestLogId, ['module_key', 'query_preview', 'request_data', 'path', 'method']);

        if (! is_string($log->module_key) || ! is_string($log->query_preview) || trim($log->query_preview) === '') {
            return;
        }

        $payload = is_array($log->request_data) ? $log->request_data : [];
        $runUrl = $this->runUrlBuilder->build(
            path: $log->path,
            method: $log->method,
            payload: $payload,
        );

        DB::transaction(function () use ($user, $log, $runUrl, $payload): void {
            // Lock the owner first, including when no saved query exists yet.
            $owner = User::query()->lockForUpdate()->findOrFail($user->id, ['id']);
            $owner->savedQueries()->latest('id')->updateOrCreate([
                'module_key' => $log->module_key,
                'path' => $log->path,
                'run_url' => $runUrl,
                ...($runUrl === null ? ['query_preview' => $log->query_preview] : []),
            ], [
                'query_preview' => $log->query_preview,
                'method' => strtoupper((string) $log->method),
                'payload' => $payload,
                'last_used_at' => now(),
            ]);
        });
    }

    public function deleteForUser(User $user, UserSavedQuery $savedQuery): void
    {
        if ($savedQuery->user_id !== $user->id) {
            return;
        }

        $savedQuery->delete();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForUser(User $user, int $limit = 40): array
    {
        return UserSavedQuery::query()
            ->whereBelongsTo($user)
            ->latest('created_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(function (UserSavedQuery $query): array {
                $payload = is_array($query->payload) ? $query->payload : [];
                $resolvedRunUrl = $this->runUrlBuilder->build(
                    path: $query->path,
                    method: $query->method,
                    payload: $payload,
                );

                return [
                    'id' => $query->id,
                    'module_key' => $query->module_key,
                    'query_preview' => $query->query_preview,
                    'run_url' => $resolvedRunUrl ?? $query->run_url,
                    'last_used_at' => $query->last_used_at?->toIso8601String(),
                    'created_at' => $query->created_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }
}
