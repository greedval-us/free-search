<?php

namespace App\Modules\Telegram\Parser;

use App\Modules\ParserSupport\ParserRunProgress;
use App\Modules\Telegram\Core\Contracts\TelegramGatewayInterface;
use App\Modules\Telegram\Enums\TelegramParserStage;
use App\Modules\Telegram\Presenters\TelegramMessagePresenter;
use RuntimeException;

final readonly class TelegramMessageCollector
{
    private const MESSAGE_LIMIT = 50;

    public function __construct(
        private TelegramGatewayInterface $telegramService,
        private TelegramMessagePresenter $messagePresenter,
    ) {}

    /**
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     */
    public function advance(array $run): array
    {
        $context = is_array($run['context'] ?? null) ? $run['context'] : [];
        $cursor = is_array($run['cursor'] ?? null) ? $run['cursor'] : [];
        $data = is_array($run['data'] ?? null) ? $run['data'] : [];
        $stats = is_array($run['stats'] ?? null) ? $run['stats'] : [];

        if (! ($data['sourceInfoLoaded'] ?? false)) {
            $info = $this->telegramService->getInfo((string) ($context['chatUsername'] ?? ''));
            if ($info?->chat === null) {
                throw new RuntimeException(__('errors.api.telegram.parser_messages_failed'));
            }
            $data['isChannel'] = (bool) $info->chat->broadcast;
            $data['sourceInfoLoaded'] = true;
        }

        $filter = [
            'peer' => (string) ($context['chatUsername'] ?? ''),
            'q' => (string) ($context['keyword'] ?? ''),
            'limit' => self::MESSAGE_LIMIT,
            'offset_id' => (int) ($cursor['messagesOffsetId'] ?? 0),
        ];

        $range = is_array($context['range'] ?? null) ? $context['range'] : [];
        if (! empty($range['minTimestamp'])) {
            $filter['min_date'] = max(0, (int) $range['minTimestamp'] - 1);
        }
        if (! empty($range['maxTimestamp'])) {
            $filter['max_date'] = (int) $range['maxTimestamp'] + 1;
        }

        $dto = $this->telegramService->getMessages($filter);
        if ($dto === null) {
            throw new RuntimeException(__('errors.api.telegram.parser_messages_failed'));
        }

        $cursor['messagesPage'] = (int) ($cursor['messagesPage'] ?? 0) + 1;
        $cursor['messagesTotalHint'] = (int) ($dto->count ?? ($cursor['messagesTotalHint'] ?? 0));
        $messageIds = is_array($data['messageIds'] ?? null) ? $data['messageIds'] : [];
        $messages = is_array($data['messages'] ?? null) ? $data['messages'] : [];
        $reactionsIndex = is_array($data['reactionsIndex'] ?? null) ? $data['reactionsIndex'] : [];

        $presented = $this->messagePresenter->presentMessages($dto->messages ?? [], (string) ($context['chatUsername'] ?? ''));
        foreach ($presented as $message) {
            if (! is_array($message)) {
                continue;
            }

            $messageId = (int) ($message['id'] ?? 0);
            if ($messageId <= 0 || isset($messageIds[$messageId])) {
                continue;
            }

            $timestamp = (int) ($message['date'] ?? 0);
            if ((! empty($range['minTimestamp']) && $timestamp < (int) $range['minTimestamp'])
                || (! empty($range['maxTimestamp']) && $timestamp > (int) $range['maxTimestamp'])) {
                continue;
            }

            $messageIds[$messageId] = true;
            $messages[] = $message;
            TelegramReactionIndex::append($reactionsIndex, $message, $messageId);
        }

        $stats['processedMessages'] = count($messages);
        $pageIds = array_values(array_filter(array_map(static fn ($message): int => (int) $message->id, $dto->messages), static fn (int $id): bool => $id > 0));
        $nextOffsetId = $pageIds === [] ? null : min($pageIds);
        $previousOffsetId = (int) ($cursor['messagesOffsetId'] ?? 0);
        if ($nextOffsetId !== null && $previousOffsetId > 0 && $nextOffsetId >= $previousOffsetId) {
            throw new RuntimeException('Telegram message pagination did not advance.');
        }
        // A short page can still have a continuation; only an empty page ends collection.
        $hasMore = $nextOffsetId !== null;
        $cursor['messagesHasMore'] = $hasMore;

        if (! $hasMore) {
            $isChannel = (bool) ($data['isChannel'] ?? false);
            $commentPostIds = [];

            if ($isChannel) {
                foreach ($messages as $message) {
                    $repliesCount = (int) ($message['repliesCount'] ?? 0);
                    if ($repliesCount > 0) {
                        $commentPostIds[] = (int) ($message['id'] ?? 0);
                    }
                }
            }

            $data['isChannel'] = $isChannel;
            $cursor['commentPostIds'] = array_values(array_filter($commentPostIds, static fn (int $id): bool => $id > 0));
            $cursor['commentPostIndex'] = 0;
            $cursor['commentOffsetId'] = 0;
            $run['stage'] = count($cursor['commentPostIds']) > 0
                ? TelegramParserStage::Comments->value
                : TelegramParserStage::Finishing->value;
            $run['progress'] = count($cursor['commentPostIds']) > 0 ? 70 : ParserRunProgress::FINISHING;
        } else {
            $cursor['messagesOffsetId'] = $nextOffsetId;
            $totalHint = max(0, (int) ($cursor['messagesTotalHint'] ?? 0));
            if ($totalHint > 0) {
                $run['progress'] = min(70, max(2, (int) floor((count($messages) / $totalHint) * 70)));
            } else {
                $run['progress'] = min(70, 2 + ((int) $cursor['messagesPage'] * 4));
            }
        }

        $data['messages'] = $messages;
        $data['messageIds'] = $messageIds;
        $data['reactionsIndex'] = $reactionsIndex;
        $run['data'] = $data;
        $run['cursor'] = $cursor;
        $run['stats'] = $stats;

        return $run;
    }
}
