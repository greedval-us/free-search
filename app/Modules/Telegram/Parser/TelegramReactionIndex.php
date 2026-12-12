<?php

namespace App\Modules\Telegram\Parser;

final class TelegramReactionIndex
{
    /**
     * @param  list<array<string, mixed>>  $index
     * @param  array<string, mixed>  $item
     */
    public static function append(array &$index, array $item, int $messageId, ?int $commentId = null): void
    {
        foreach (($item['reactions'] ?? []) as $reaction) {
            $index[] = [
                'entityType' => $commentId === null ? 'message' : 'comment',
                'messageId' => $messageId,
                'commentId' => $commentId,
                'reactionKey' => (string) ($reaction['key'] ?? ''),
                'reaction' => (string) ($reaction['emoji'] ?? ''),
                'count' => (int) ($reaction['count'] ?? 0),
                'senderIds' => is_array($reaction['senderIds'] ?? null) ? array_map('intval', $reaction['senderIds']) : [],
            ];
        }
    }
}
