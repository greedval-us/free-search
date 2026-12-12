<?php

namespace App\Modules\Telegram\Presenters;

use App\Modules\Telegram\DTO\Request\SearchMessagesDTO;
use App\Modules\Telegram\DTO\Response\Info\ChannelInfoDTO;
use App\Modules\Telegram\DTO\Response\Messages\ChannelMessagesDTO;
use Illuminate\Support\Arr;

final class TelegramPublicResponseMapper
{
    public function info(?array $data): ?ChannelInfoDTO
    {
        if (! in_array($data['type'] ?? '', ['channel', 'supergroup'], true)
            || ($data['Chat']['_'] ?? $data['chat']['_'] ?? '') !== 'channel') {
            return null;
        }

        $result = Arr::only($data, ['channel_id', 'bot_api_id', 'type', 'id', 'inserted']);
        $result['Chat'] = Arr::only($data['Chat'] ?? $data['chat'] ?? [], [
            '_', 'id', 'title', 'username', 'usernames', 'photo', 'date', 'broadcast', 'megagroup',
            'verified', 'restricted', 'min', 'scam', 'fake', 'has_link', 'has_geo', 'forum',
            'gigagroup', 'signatures', 'participants_count',
        ]);
        $result['full'] = Arr::only($data['full'] ?? [], [
            '_', 'id', 'about', 'participants_count', 'chat_photo', 'pinned_msg_id',
            'available_reactions', 'reactions_limit', 'slowmode_seconds', 'ttl_period', 'stargifts_count',
        ]);

        return new ChannelInfoDTO($this->removeInternalIdentifiers($result));
    }

    public function messages(?array $data, array $parameters): ?ChannelMessagesDTO
    {
        if (! is_array($data) || ! in_array($data['_'] ?? '', ['messages.messages', 'messages.messagesSlice', 'messages.channelMessages'], true)
            || ! is_array($data['messages'] ?? null) || ! array_is_list($data['messages'])) {
            return null;
        }
        foreach ($data['messages'] as $message) {
            if (! is_array($message) || (int) ($message['id'] ?? 0) <= 0) {
                return null;
            }
        }

        if (SearchMessagesDTO::usesHistory($parameters) && ($parameters['min_date'] > 0 || $parameters['max_date'] > 0)) {
            // getHistory supports an upper date cursor, but has no lower date filter.
            $data['messages'] = array_values(array_filter($data['messages'], static function (array $message) use ($parameters): bool {
                $date = (int) ($message['date'] ?? 0);

                return $date > $parameters['min_date'] && ($parameters['max_date'] === 0 || $date < $parameters['max_date']);
            }));
        }

        return new ChannelMessagesDTO($data);
    }

    public function comments(?array $result): array
    {
        if (! isset($result[0]) || ! is_array($result[0]) || isset($result[0]['error'])
            || ! is_array($result[0]['comments'] ?? null)) {
            return $this->failedCommentsPage();
        }

        return [
            'ok' => true,
            'items' => $result[0]['comments'],
            'nextOffsetId' => isset($result[0]['next_offset_id']) ? (int) $result[0]['next_offset_id'] : null,
            'hasMore' => (bool) ($result[0]['has_more'] ?? false),
            'total' => (int) ($result[0]['total'] ?? 0),
        ];
    }

    public function failedCommentsPage(): array
    {
        return ['ok' => false, 'items' => [], 'nextOffsetId' => null, 'hasMore' => false, 'total' => 0];
    }

    private function removeInternalIdentifiers(array $payload): array
    {
        unset($payload['access_hash'], $payload['file_reference']);
        foreach ($payload as $key => $value) {
            if (is_array($value) || is_object($value)) {
                $payload[$key] = $this->removeInternalIdentifiers((array) $value);
            }
        }

        return $payload;
    }
}
