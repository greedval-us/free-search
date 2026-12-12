<?php

namespace App\Modules\Telegram\Parser;

use App\Modules\ParserSupport\ParserRunProgress;
use App\Modules\Telegram\Core\Contracts\TelegramGatewayInterface;
use App\Modules\Telegram\DTO\Response\Messages\ChannelMessagesDTO;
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

        $range = is_array($context['range'] ?? null) ? $context['range'] : [];
        $offset = (int) ($cursor['messagesOffsetId'] ?? 0);
        $filter = $this->filters($context, $range, $offset);
        $page = $this->telegramService->getMessages($filter);
        if ($page === null) {
            throw new RuntimeException(__('errors.api.telegram.parser_messages_failed'));
        }

        $nextOffset = $this->nextOffset($page, $offset);
        $cursor['messagesPage'] = (int) ($cursor['messagesPage'] ?? 0) + 1;
        $cursor['messagesTotalHint'] = $page->count;
        $cursor['messagesHasMore'] = $nextOffset !== null;

        $presented = $this->messagePresenter->presentMessages($page->messages, $filter['peer']);
        $data = $this->appendMessages($data, $presented, $range);
        $stats['processedMessages'] = count($data['messages']);

        if ($nextOffset !== null) {
            $cursor['messagesOffsetId'] = $nextOffset;
            $run['progress'] = $this->progress($stats['processedMessages'], $page->count, $cursor['messagesPage']);
        } else {
            $posts = ($data['isChannel'] ?? false) ? $this->commentPostIds($data['messages']) : [];
            $cursor['commentPostIds'] = $posts;
            $cursor['commentPostIndex'] = 0;
            $cursor['commentOffsetId'] = 0;
            $run['stage'] = $posts === [] ? TelegramParserStage::Finishing->value : TelegramParserStage::Comments->value;
            $run['progress'] = $posts === [] ? ParserRunProgress::FINISHING : TelegramParserStage::COMMENTS_START_PROGRESS;
        }

        $run['data'] = $data;
        $run['cursor'] = $cursor;
        $run['stats'] = $stats;

        return $run;
    }

    private function filters(array $context, array $range, int $offset): array
    {
        $filter = [
            'peer' => (string) ($context['chatUsername'] ?? ''),
            'q' => (string) ($context['keyword'] ?? ''),
            'limit' => self::MESSAGE_LIMIT,
            'offset_id' => $offset,
        ];

        if (! empty($range['minTimestamp'])) {
            $filter['min_date'] = max(0, (int) $range['minTimestamp'] - 1);
        }
        if (! empty($range['maxTimestamp'])) {
            $filter['max_date'] = (int) $range['maxTimestamp'] + 1;
        }

        return $filter;
    }

    private function nextOffset(ChannelMessagesDTO $page, int $previous): ?int
    {
        // Advance on raw IDs, even when the page is short or every message is filtered out.
        $next = null;
        foreach ($page->messages as $message) {
            if ($message->id > 0 && ($next === null || $message->id < $next)) {
                $next = $message->id;
            }
        }

        if ($next !== null && $previous > 0 && $next >= $previous) {
            throw new RuntimeException('Telegram message pagination did not advance.');
        }

        return $next;
    }

    private function appendMessages(array $data, array $presented, array $range): array
    {
        $messageIds = is_array($data['messageIds'] ?? null) ? $data['messageIds'] : [];
        $messages = is_array($data['messages'] ?? null) ? $data['messages'] : [];
        $reactionsIndex = is_array($data['reactionsIndex'] ?? null) ? $data['reactionsIndex'] : [];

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

        $data['messages'] = $messages;
        $data['messageIds'] = $messageIds;
        $data['reactionsIndex'] = $reactionsIndex;

        return $data;
    }

    /** @return list<int> */
    private function commentPostIds(array $messages): array
    {
        $ids = [];
        foreach ($messages as $message) {
            $id = (int) ($message['id'] ?? 0);
            if ($id > 0 && (int) ($message['repliesCount'] ?? 0) > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private function progress(int $processed, int $total, int $page): int
    {
        $end = TelegramParserStage::COMMENTS_START_PROGRESS;
        $progress = $total > 0 ? intdiv($processed * $end, $total) : 2 + $page * 4;

        return min($end, max(2, $progress));
    }
}
