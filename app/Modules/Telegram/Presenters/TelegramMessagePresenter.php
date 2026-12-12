<?php

namespace App\Modules\Telegram\Presenters;

use App\Modules\Telegram\Enums\TelegramMediaKind;

class TelegramMessagePresenter
{
    public function __construct(
        private readonly TelegramReactionPresenter $reactions = new TelegramReactionPresenter,
        private readonly TelegramGiftPresenter $gifts = new TelegramGiftPresenter,
    ) {}

    public function presentMessages(array $messages, string $chatUsername): array
    {
        $items = [];

        foreach ($messages as $message) {
            $reactions = $this->reactions->present($message);

            $items[] = [
                'id' => $message->id,
                'date' => $message->date,
                'message' => $message->message,
                'fromId' => $message->from_id,
                'authorId' => $this->extractAuthorId($message),
                'peerId' => $message->peer_id,
                'views' => $message->views,
                'forwards' => $message->forwards,
                'postAuthor' => $message->post_author,
                'authorSignature' => $message->author_signature,
                'repliesCount' => $message->replies?->replies,
                'telegramUrl' => $this->buildTelegramUrl($chatUsername, $message->id),
                'media' => $this->extractMediaSummary($message),
                'reactions' => $reactions['items'],
                'reactionSenderIds' => $reactions['senderIds'],
                'gifts' => $this->gifts->present($message),
            ];
        }

        return $this->normalizeUtf8($items);
    }

    public function resolveNextOffsetId(array $messages): ?int
    {
        if (empty($messages)) {
            return null;
        }

        $last = end($messages);

        return $last?->id ?: null;
    }

    private function buildTelegramUrl(string $chatUsername, int $messageId): ?string
    {
        $chatUsername = trim($chatUsername);
        if ($chatUsername === '' || $messageId <= 0) {
            return null;
        }

        return sprintf('https://telegram.me/%s/%d', $chatUsername, $messageId);
    }

    private function extractMediaSummary(object $message): array
    {
        $raw = is_array($message->raw ?? null) ? $message->raw : [];
        $mediaType = null;

        if (is_object($message->media) && isset($message->media->media_type_name)) {
            $mediaType = $message->media->media_type_name;
        } elseif (is_array($message->media) && isset($message->media['_'])) {
            $mediaType = (string) $message->media['_'];
        } elseif (isset($raw['media']['_'])) {
            $mediaType = (string) $raw['media']['_'];
        }

        $kind = TelegramMediaKind::fromRawType($mediaType);

        return [
            'hasMedia' => $kind->hasMedia(),
            'type' => $kind->value,
            'label' => $kind->label(),
            'rawType' => $mediaType,
        ];
    }

    private function extractAuthorId(object $message): ?int
    {
        $raw = is_array($message->raw ?? null) ? $message->raw : [];
        $from = is_array($raw['from_id'] ?? null) ? $raw['from_id'] : null;

        if (is_array($from)) {
            foreach (['user_id', 'channel_id', 'chat_id'] as $key) {
                if (isset($from[$key])) {
                    return (int) $from[$key];
                }
            }
        }

        $fallback = (int) ($message->from_id ?? 0);

        return $fallback > 0 ? $fallback : null;
    }

    private function normalizeUtf8(mixed $value): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->normalizeUtf8($item);
            }

            return $value;
        }

        if (! is_string($value)) {
            return $value;
        }

        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        $normalized = @iconv('UTF-8', 'UTF-8//IGNORE', $value);

        return is_string($normalized) ? $normalized : '';
    }
}
