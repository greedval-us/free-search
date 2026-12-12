<?php

namespace App\Modules\Telegram\Parser;

use App\Modules\ParserSupport\ParserRunProgress;
use App\Modules\Telegram\Core\Contracts\TelegramGatewayInterface;
use App\Modules\Telegram\Enums\TelegramParserStage;
use App\Modules\Telegram\Presenters\TelegramCommentPresenter;
use RuntimeException;

final readonly class TelegramCommentCollector
{
    public function __construct(
        private TelegramGatewayInterface $telegramService,
        private TelegramCommentPresenter $commentPresenter,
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

        $postIds = is_array($cursor['commentPostIds'] ?? null) ? array_map('intval', $cursor['commentPostIds']) : [];
        $postIndex = (int) ($cursor['commentPostIndex'] ?? 0);
        if ($postIndex >= count($postIds)) {
            $run['stage'] = TelegramParserStage::Finishing->value;
            $run['progress'] = ParserRunProgress::FINISHING;

            return $run;
        }

        $postId = $postIds[$postIndex];
        $offsetId = (int) ($cursor['commentOffsetId'] ?? 0);

        $page = $this->telegramService->getComments(
            (string) ($context['chatUsername'] ?? ''),
            $postId,
            TelegramGatewayInterface::DEFAULT_COMMENTS_LIMIT,
            $offsetId
        );
        if (($page['ok'] ?? true) !== true) {
            throw new RuntimeException('Unable to load Telegram comments.');
        }
        $presented = $this->commentPresenter->present($page, TelegramGatewayInterface::DEFAULT_COMMENTS_LIMIT, $offsetId);

        $commentIds = is_array($data['commentIds'] ?? null) ? $data['commentIds'] : [];
        $commentsIndex = is_array($data['commentsIndex'] ?? null) ? $data['commentsIndex'] : [];
        $reactionsIndex = is_array($data['reactionsIndex'] ?? null) ? $data['reactionsIndex'] : [];
        $items = is_array($presented['items'] ?? null) ? $presented['items'] : [];

        foreach ($items as $comment) {
            if (! is_array($comment)) {
                continue;
            }

            $commentId = (int) ($comment['id'] ?? 0);
            if ($commentId <= 0) {
                continue;
            }

            $compositeId = $postId.':'.$commentId;
            if (isset($commentIds[$compositeId])) {
                continue;
            }

            $commentIds[$compositeId] = true;
            $comment['postId'] = $postId;
            $commentsIndex[] = $comment;
            $stats['processedComments'] = (int) ($stats['processedComments'] ?? 0) + 1;

            TelegramReactionIndex::append($reactionsIndex, $comment, $postId, $commentId);
        }

        $hasMore = (bool) ($presented['pagination']['hasMore'] ?? false);
        $nextOffsetId = (int) ($presented['pagination']['nextOffsetId'] ?? 0);

        if ($hasMore && ($nextOffsetId <= 0 || ($offsetId > 0 && $nextOffsetId >= $offsetId))) {
            throw new RuntimeException('Telegram comment pagination did not advance.');
        }

        if ($hasMore && $nextOffsetId > 0) {
            $cursor['commentOffsetId'] = $nextOffsetId;
        } else {
            $cursor['commentPostIndex'] = $postIndex + 1;
            $cursor['commentOffsetId'] = 0;
        }

        $processedPosts = (int) ($cursor['commentPostIndex'] ?? 0);
        $run['progress'] = ParserRunProgress::towardsFinishing(TelegramParserStage::COMMENTS_START_PROGRESS, $processedPosts, count($postIds));
        if ($processedPosts >= count($postIds)) {
            $run['stage'] = TelegramParserStage::Finishing->value;
        }

        $data['commentIds'] = $commentIds;
        $data['commentsIndex'] = $commentsIndex;
        $data['reactionsIndex'] = $reactionsIndex;
        $run['data'] = $data;
        $run['cursor'] = $cursor;
        $run['stats'] = $stats;

        return $run;
    }
}
