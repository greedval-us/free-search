<?php

namespace App\Modules\Telegram\Presenters;

final class TelegramSenderIds
{
    /** @return list<int> */
    public static function collect(array $payload): array
    {
        $ids = [];
        self::append($payload, $ids);

        return array_keys($ids);
    }

    private static function append(array $payload, array &$ids): void
    {
        foreach ($payload as $key => $value) {
            if (in_array($key, ['from_id', 'peer_id', 'sender_id', 'actor_id', 'user_id', 'channel_id', 'chat_id'], true)) {
                $id = self::extractPeerId($value);
                if ($id !== null) {
                    $ids[$id] = true;
                }
            }

            if (is_array($value)) {
                self::append($value, $ids);
            }
        }
    }

    private static function extractPeerId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && ctype_digit($value)) {
            $id = (int) $value;

            return $id > 0 ? $id : null;
        }

        if (is_array($value)) {
            foreach (['user_id', 'channel_id', 'chat_id'] as $key) {
                if (isset($value[$key])) {
                    $id = (int) $value[$key];

                    return $id > 0 ? $id : null;
                }
            }
        }

        return null;
    }
}
