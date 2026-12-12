<?php

namespace App\Modules\Telegram\Presenters;

final class TelegramGiftPresenter
{
    public function present(object $message): array
    {
        $raw = is_array($message->raw ?? null) ? $message->raw : [];
        $entries = [];

        $this->collectGiftEntries($raw['action'] ?? null, $entries);
        $this->collectGiftEntries($raw['media'] ?? null, $entries);

        $senderIds = [];
        $types = [];

        foreach ($entries as $entry) {
            $senderIds = array_merge($senderIds, $entry['senderIds']);
            $types[] = $entry['label'];
        }

        return [
            'hasGift' => ! empty($entries),
            'types' => array_values(array_unique($types)),
            'senderIds' => array_values(array_unique($senderIds)),
            'entries' => array_values($entries),
        ];
    }

    private function collectGiftEntries(mixed $payload, array &$entries): void
    {
        if (! is_array($payload)) {
            return;
        }

        $type = isset($payload['_']) ? (string) $payload['_'] : null;
        if ($type !== null) {
            $key = strtolower($type);
            if (str_contains($key, 'gift') || str_contains($key, 'star')) {
                $entries[$key] = [
                    'key' => $key,
                    'label' => $type,
                    'senderIds' => array_values(array_unique(array_merge(
                        $entries[$key]['senderIds'] ?? [],
                        TelegramSenderIds::collect($payload)
                    ))),
                ];
            }
        }

        foreach ($payload as $value) {
            if (is_array($value)) {
                $this->collectGiftEntries($value, $entries);
            }
        }
    }
}
