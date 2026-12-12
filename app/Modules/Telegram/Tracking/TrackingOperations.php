<?php

namespace App\Modules\Telegram\Tracking;

use App\Models\User;
use App\Modules\Telegram\Tracking\Jobs\ValidateTrackingSources;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final readonly class TrackingOperations
{
    public function __construct(private TrackingConfig $config) {}

    public function start(User $user, array $input, bool $create): string
    {
        $this->config->ensureQueue();
        $lifetime = $this->config->integer('validation_timeout_seconds');
        $id = (string) Str::uuid();
        $fingerprint = hash_hmac('sha256', serialize([$user->id, $create, $input]), config('app.key'));
        $deduplicationKey = 'telegram-tracking:validation:'.$fingerprint;

        if (! Cache::add($deduplicationKey, $id, $lifetime)) {
            return Cache::get($deduplicationKey) ?? throw new TrackingException('busy');
        }

        $key = $this->key($user->id, $id);
        try {
            if (! Cache::put($key, ['pending' => true], $lifetime)) {
                throw new TrackingException('queue_unavailable');
            }
            Bus::dispatch(new ValidateTrackingSources(
                $user->id, $id, $input, $create, $deduplicationKey, now()->timestamp + $lifetime,
            ));
        } catch (Throwable $exception) {
            Cache::forget($key);
            Cache::forget($deduplicationKey);
            Log::warning('Telegram tracking validation dispatch failed.', ['exception_class' => $exception::class]);

            throw new TrackingException('queue_unavailable');
        }

        return $id;
    }

    public function status(int $userId, string $id): array
    {
        $state = Cache::get($this->key($userId, $id));
        if ($state === null) {
            throw new TrackingException('validation_expired');
        }
        if (isset($state['error'])) {
            throw new TrackingException($state['error']);
        }

        return $state;
    }

    public function key(int $userId, string $id): string
    {
        return "telegram-tracking:operation:{$userId}:{$id}";
    }
}
