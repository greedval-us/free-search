<?php

namespace App\Modules\Telegram;

use App\Exceptions\PublicException;
use App\Facades\MadelineProto;
use App\Modules\Telegram\Access\PublicTelegramSource;
use App\Modules\Telegram\Actions\Request\CommentsAction;
use App\Modules\Telegram\Actions\Request\InfoAction;
use App\Modules\Telegram\Actions\Request\MessagesAction;
use App\Modules\Telegram\Core\Contracts\TelegramGatewayInterface;
use App\Modules\Telegram\DTO\Request\SearchMessagesDTO;
use App\Modules\Telegram\DTO\Response\Info\ChannelInfoDTO;
use App\Modules\Telegram\DTO\Response\Messages\ChannelMessagesDTO;
use App\Modules\Telegram\DTO\Response\Participants\ChannelParticipantsDTO;
use App\Modules\Telegram\Presenters\TelegramPublicResponseMapper;
use App\Support\MadelineProto\MadelineProtoManager;
use danog\MadelineProto\API;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

class TelegramService implements TelegramGatewayInterface
{
    private const MIN_COMMENTS_LIMIT = 1;

    private const COMMENTS_MAX_PAGES = 1;

    public function __construct(
        private readonly InfoAction $infoAction,
        private readonly MessagesAction $messagesAction,
        private readonly TelegramPublicResponseMapper $responses,
        private readonly CommentsAction $commentsAction,
    ) {}

    public function getInfo(string $id): ?ChannelInfoDTO
    {
        if (PublicTelegramSource::username($id) === null) {
            return null;
        }

        try {
            return $this->responses->info($this->infoAction->execute(id: $id));
        } catch (\Throwable $e) {
            Log::warning('[TelegramService::getInfo] Failed to load channel info', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function getMessages(array $filter): ?ChannelMessagesDTO
    {
        if (PublicTelegramSource::username($filter['peer'] ?? $filter['chatUsername'] ?? $filter['chat'] ?? null) === null
            || filled($filter['from_id'] ?? null) || filled($filter['saved_peer_id'] ?? null)
            || isset($filter['authorId'])) {
            return null;
        }

        try {
            $parameters = SearchMessagesDTO::fromArray(params: $filter)->toArray();

            return $this->responses->messages($this->messagesAction->execute(filter: $parameters), $parameters);
        } catch (PublicException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('[TelegramService::getMessages] Failed to load messages', [
                'filter' => $this->sanitizeFilterForLogs($filter),
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function getParticipants(array $filter): ?ChannelParticipantsDTO
    {
        // A public channel does not make its membership public to an unprivileged user.
        return null;
    }

    public function getComments(
        string $channel,
        int $postId,
        int $limit = self::DEFAULT_COMMENTS_LIMIT,
        int $offsetId = self::INITIAL_COMMENTS_OFFSET_ID,
    ): array {
        try {
            if (PublicTelegramSource::username($channel) === null) {
                return $this->responses->failedCommentsPage();
            }

            $safeLimit = max(self::MIN_COMMENTS_LIMIT, min($limit, self::MAX_MESSAGES_PER_PAGE));
            $result = $this->commentsAction->execute(
                channelId: $channel,
                postIds: [$postId],
                delayMs: 0,
                commentsPerRequest: $safeLimit,
                maxPages: self::COMMENTS_MAX_PAGES,
                offsetId: max(self::INITIAL_COMMENTS_OFFSET_ID, $offsetId),
            );

            return $this->responses->comments($result);
        } catch (PublicException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('[TelegramService::getComments] Failed to load comments', [
                'channel' => $channel,
                'post_id' => $postId,
                'limit' => $limit,
                'offset_id' => $offsetId,
                'error' => $e->getMessage(),
            ]);

            return $this->responses->failedCommentsPage();
        }
    }

    public function getMessageMedia(string $channel, int $messageId): ?array
    {
        if (PublicTelegramSource::username($channel) === null || $messageId <= 0) {
            return null;
        }

        try {
            $client = $this->madeline();
            $source = PublicTelegramSource::resolveWithClient($client, $channel);
            if ($source === null) {
                return null;
            }
            $response = $client->channels->getMessages(channel: $source['channel'], id: [$messageId]);

            $messages = is_array($response['messages'] ?? null) ? $response['messages'] : [];
            $message = $messages[0] ?? null;

            if (! is_array($message) || (int) ($message['id'] ?? 0) !== $messageId
                || ! PublicTelegramSource::matchesPeer($message['peer_id'] ?? null, $source['id'])
                || ($message['noforwards'] ?? false)) {
                return null;
            }

            $media = $message['media'] ?? null;
            if (! is_array($media)) {
                return null;
            }

            $downloadInfo = $client->getDownloadInfo($media);
            if (! is_array($downloadInfo) || empty($downloadInfo)) {
                return null;
            }

            return [
                'downloadToFile' => static fn (string $path): string => $client->downloadToFile($media, $path),
                'download' => Arr::only($downloadInfo, ['name', 'ext']),
            ];
        } catch (PublicException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('[TelegramService::getMessageMedia] Failed to load media', [
                'channel' => $channel,
                'message_id' => $messageId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function madeline(): API
    {
        /** @var MadelineProtoManager $manager */
        $manager = MadelineProto::getFacadeRoot();

        return $manager->authorizedClient();
    }

    private function sanitizeFilterForLogs(array $filter): array
    {
        $sensitiveKeys = ['api_hash', 'api_id', 'token', 'password', 'session', 'phone'];
        foreach ($sensitiveKeys as $key) {
            if (array_key_exists($key, $filter)) {
                $filter[$key] = '[redacted]';
            }
        }

        return $filter;
    }
}
