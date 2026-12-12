<?php

namespace App\Modules\Telegram\Actions\Request;

use App\Modules\ParserSupport\ParserRunSourceRequestBudget;
use App\Modules\Telegram\Access\PublicTelegramSource;
use App\Modules\Telegram\Actions\AbstractTelegramAction;
use App\Modules\Telegram\Core\Contracts\TelegramGatewayInterface;
use Closure;
use danog\DialogId\DialogId;
use danog\MadelineProto\API;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

class CommentsAction extends AbstractTelegramAction
{
    public function __construct(private readonly ParserRunSourceRequestBudget $budget) {}

    public function execute(
        string $channelId,
        array $postIds,
        int $delayMs = 500,
        int $commentsPerRequest = TelegramGatewayInterface::MAX_MESSAGES_PER_PAGE,
        int $maxPages = 10,
        int $offsetId = 0
    ): array {
        $results = [];
        $client = $this->madeline();
        $postIds = array_values(
            array_filter(
                array_unique(array_map('intval', $postIds)),
                static fn (int $id): bool => $id > 0
            )
        );

        $commentsPerRequest = max(1, min($commentsPerRequest, TelegramGatewayInterface::MAX_MESSAGES_PER_PAGE));
        $maxPages = max(1, $maxPages);
        $delayMs = max(0, $delayMs);

        foreach ($postIds as $postId) {
            try {
                $thread = $this->threadForPost($client, $channelId, $postId);
                $this->pause($delayMs);

                $commentsPage = $this->loadComments(
                    request: fn (array $parameters): array => $client->messages->getReplies(...$parameters),
                    peer: $thread['peer'],
                    postId: $thread['id'],
                    limit: $commentsPerRequest,
                    maxPages: $maxPages,
                    offsetId: $offsetId,
                    delayMs: $delayMs,
                );

                $results[] = [
                    'post_id' => $postId,
                    'comments' => $commentsPage['messages'],
                    'next_offset_id' => $commentsPage['next_offset_id'],
                    'has_more' => $commentsPage['has_more'],
                    'total' => $commentsPage['total'],
                ];
            } catch (Throwable $e) {
                $this->logError($e, ['channel' => $channelId, 'post_id' => $postId]);

                $results[] = [
                    'post_id' => $postId,
                    'error' => 'comments_unavailable',
                    'comments' => [],
                    'next_offset_id' => null,
                    'has_more' => false,
                    'total' => 0,
                ];
            }
        }

        return $results;
    }

    /** @return array{peer: array, id: int} */
    private function threadForPost(API $client, string $channelId, int $postId): array
    {
        $source = $this->publicSource($client, $channelId);
        if ($source === null) {
            throw new RuntimeException('Telegram source is unavailable.');
        }

        return $this->resolveThread(
            $source,
            $postId,
            fn (): ?array => $this->discussion($client, $channelId, $source),
            fn (array $peer, int $id): array => $this->executeWithRetry(
                fn () => $client->messages->getDiscussionMessage(peer: $peer, msg_id: $id),
                ['channel' => $channelId, 'post_id' => $id],
            ),
        );
    }

    private function discussion(API $client, string $channelId, array $source): ?array
    {
        return PublicTelegramSource::resolveDiscussion(
            $source,
            fn (array $peer): array => $this->executeWithRetry(
                fn () => $client->getFullInfo(DialogId::fromSupergroupOrChannelId((int) $peer['channel_id'])),
                ['channel' => $channelId],
            ),
            function (int $id) use ($client): array {
                $this->budget->charge();

                return $client->getInfo($id);
            },
            fn (string $username): array => PublicTelegramSource::refreshedInfo($client, $username),
        );
    }

    /** @return array{peer: array, id: int} */
    protected function resolveThread(array $source, int $postId, Closure $resolveDiscussion, Closure $getDiscussionMessage): array
    {
        if (! ($source['chat']['broadcast'] ?? false)) {
            return ['peer' => $source['peer'], 'id' => $postId];
        }

        $discussion = $resolveDiscussion();
        if ($discussion === null) {
            throw new RuntimeException('Telegram discussion is unavailable.');
        }

        $response = $getDiscussionMessage($source['peer'], $postId);
        $messages = $response['messages'] ?? null;
        if (($response['_'] ?? '') !== 'messages.discussionMessage' || ! is_array($messages) || ! array_is_list($messages)) {
            throw new RuntimeException('Telegram returned an invalid discussion.');
        }

        // The discussion history is returned in reverse order, with the forwarded post last.
        $root = end($messages);
        $rootId = (int) ($root['id'] ?? 0);
        $forwardedFrom = $root['fwd_from']['from_id'] ?? $root['from_id'] ?? null;
        if (($root['_'] ?? '') !== 'message' || $rootId <= 0
            || ! PublicTelegramSource::matchesPeer($root['peer_id'] ?? null, $discussion['id'])
            || ! PublicTelegramSource::matchesPeer($forwardedFrom, $source['id'])
            || (int) ($root['fwd_from']['channel_post'] ?? 0) !== $postId) {
            throw new RuntimeException('Telegram returned an invalid discussion root.');
        }

        return ['peer' => $discussion['peer'], 'id' => $rootId];
    }

    protected function loadComments(
        Closure $request,
        array $peer,
        int $postId,
        int $limit,
        int $maxPages,
        int $offsetId,
        int $delayMs
    ): array {
        $messages = [];
        $nextOffsetId = null;
        $total = 0;

        for ($page = 1; $page <= $maxPages; $page++) {
            $batch = $this->readPage($request, $peer, $postId, $limit, $offsetId, $page);
            $total = $batch['total'] ?? $total;
            $nextOffsetId = $batch['next_offset_id'];
            if ($nextOffsetId === null) {
                break;
            }

            array_push($messages, ...$batch['messages']);
            $offsetId = $nextOffsetId;
            if ($page < $maxPages) {
                $this->pause($delayMs);
            }
        }

        return [
            'messages' => $messages,
            'next_offset_id' => $nextOffsetId,
            'has_more' => $nextOffsetId !== null,
            'total' => $total,
        ];
    }

    /** @return array{messages: list<array>, next_offset_id: int|null, total: int|null} */
    private function readPage(Closure $request, array $peer, int $postId, int $limit, int $offsetId, int $page): array
    {
        $response = $this->executeWithRetry(
            callback: fn () => $request([
                'peer' => $peer,
                'msg_id' => $postId,
                'offset_id' => $offsetId,
                'offset_date' => 0,
                'add_offset' => 0,
                'limit' => $limit,
                'max_id' => 0,
                'min_id' => 0,
                'hash' => [],
            ]),
            context: ['post_id' => $postId, 'page' => $page],
        );

        $messages = $response['messages'] ?? null;
        if (! in_array($response['_'] ?? '', ['messages.messages', 'messages.messagesSlice', 'messages.channelMessages'], true)
            || ! is_array($messages) || ! array_is_list($messages)) {
            throw new RuntimeException('Telegram returned an invalid comments page.');
        }

        $nextOffsetId = null;
        foreach ($messages as $message) {
            if (! is_array($message) || (int) ($message['id'] ?? 0) <= 0
                || ! PublicTelegramSource::matchesPeer($message['peer_id'] ?? null, (int) $peer['channel_id'])) {
                throw new RuntimeException('Telegram returned an invalid comment.');
            }
            $id = (int) $message['id'];
            $nextOffsetId = $nextOffsetId === null ? $id : min($nextOffsetId, $id);
        }

        if ($nextOffsetId !== null && $offsetId > 0 && $nextOffsetId >= $offsetId) {
            throw new RuntimeException('Telegram comment pagination did not advance.');
        }

        return [
            'messages' => $messages,
            'next_offset_id' => $nextOffsetId,
            'total' => isset($response['count']) ? (int) $response['count'] : null,
        ];
    }

    private function pause(int $delayMs): void
    {
        if ($delayMs > 0) {
            Sleep::for($delayMs)->milliseconds();
        }
    }
}
