<?php

namespace App\Modules\Telegram\Tracking\Jobs;

use App\Models\User;
use App\Modules\Telegram\Tracking\TrackingException;
use App\Modules\Telegram\Tracking\TrackingOperations;
use App\Modules\Telegram\Tracking\TrackingService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class ValidateTrackingSources implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $timeout;

    public bool $failOnTimeout = true;

    public int $maxExceptions = 1;

    public function __construct(
        private readonly int $userId,
        private readonly string $id,
        private readonly array $input,
        private readonly bool $create,
        private readonly string $deduplicationKey,
        private readonly int $deadline,
    ) {
        $this->timeout = (int) config('telegram_tracking.queue.timeout');
        $this->onConnection(config('telegram_tracking.queue.connection'));
        $this->onQueue(config('telegram_tracking.queue.name'));
    }

    public function retryUntil(): int
    {
        return $this->deadline;
    }

    public function handle(TrackingService $service, TrackingOperations $operations): void
    {
        $key = $operations->key($this->userId, $this->id);
        $lock = Cache::lock($key.':lock', max($this->timeout, $this->deadline - now()->timestamp) + 1);
        if (! $lock->get()) {
            return;
        }

        $keepLock = false;
        try {
            if (! (Cache::get($key)['pending'] ?? false)) {
                return;
            }
            $result = $this->process($service);
            if ($result !== null) {
                $this->finish($key, $result);
            }
        } catch (Throwable $exception) {
            Log::warning('Telegram tracking operation cache failed.', ['exception_class' => $exception::class]);

            // A committed creation must stay locked until the pending entry expires.
            $keepLock = isset($result['id']);
        } finally {
            if (! $keepLock) {
                $lock->release();
            }
        }
    }

    private function process(TrackingService $service): ?array
    {
        try {
            if (now()->timestamp + $this->timeout > $this->deadline) {
                throw new TrackingException('validation_expired');
            }
            $user = User::query()->find($this->userId);
            if ($user === null || $user->isBlocked() || ! $user->hasVerifiedEmail()) {
                throw new TrackingException('account_unavailable');
            }

            return $this->create
                ? ['id' => $service->create($user, $this->input, $this->deadline)->id]
                : ['groups' => $service->validateGroups($this->input['groups'])];
        } catch (TrackingException $exception) {
            if (in_array($exception->reason, ['busy', 'cooldown'], true) && $exception->retryAfter > 0
                && now()->timestamp + $exception->retryAfter + $this->timeout <= $this->deadline) {
                $this->release($exception->retryAfter);

                return null;
            }

            return ['error' => $exception->reason];
        } catch (Throwable $exception) {
            Log::warning('Telegram tracking validation failed.', ['exception_class' => $exception::class]);

            return ['error' => 'queue_unavailable'];
        }
    }

    private function finish(string $key, array $result): void
    {
        retry(2, static function () use ($key, $result): void {
            if (! Cache::put($key, $result, (int) config('telegram_tracking.validation_timeout_seconds'))) {
                throw new RuntimeException('Failed to store Telegram tracking result.');
            }
        });
        // A lost success response can safely be retried without creating a second task.
        if (! isset($result['id']) && Cache::get($this->deduplicationKey) === $this->id) {
            Cache::forget($this->deduplicationKey);
        }
    }
}
