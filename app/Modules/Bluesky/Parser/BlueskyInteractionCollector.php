<?php

namespace App\Modules\Bluesky\Parser;

use App\Modules\Bluesky\Actions\Request\LoadPostLikesAction;
use App\Modules\Bluesky\Actions\Request\LoadPostRepostsAction;
use App\Modules\Bluesky\Actions\Request\LoadPostThreadAction;
use App\Modules\Bluesky\DTO\Parser\BlueskyParserCollectedDataDTO;
use App\Modules\Bluesky\DTO\Parser\BlueskyParserStateDTO;
use App\Modules\Bluesky\Enums\BlueskyParserInteractionKind;
use App\Modules\Bluesky\Enums\BlueskyParserStage;
use App\Modules\Bluesky\Support\BlueskyModuleConfig;
use RuntimeException;

final readonly class BlueskyInteractionCollector
{
    public function __construct(
        private BlueskyModuleConfig $config,
        private LoadPostLikesAction $loadPostLikesAction,
        private LoadPostRepostsAction $loadPostRepostsAction,
        private LoadPostThreadAction $loadPostThreadAction,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function advance(BlueskyParserStateDTO $state): array
    {
        $data = $state->data();
        $cursor = $state->cursor();

        $postIndex = $cursor->interactionPostIndex();
        if ($postIndex >= $data->authoredCount()) {
            $state->setStage(BlueskyParserStage::Finishing);
            $state->setProgress(95);

            return $state->toArray();
        }

        $post = $data->authoredItem($postIndex);
        $postUri = (string) ($post['uri'] ?? '');
        $postCid = (string) ($post['cid'] ?? '');
        $kind = $cursor->interactionKind();

        if ($postUri === '') {
            return $this->moveToNextInteractionPost($state, $postIndex);
        }

        return match ($kind) {
            BlueskyParserInteractionKind::Likes => $this->collectPostLikes($state, $postUri, $postCid, $postIndex),
            BlueskyParserInteractionKind::Reposts => $this->collectPostReposts($state, $postUri, $postCid, $postIndex),
            BlueskyParserInteractionKind::Replies => $this->collectPostReplies($state, $postUri, $postIndex),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function collectPostLikes(
        BlueskyParserStateDTO $state,
        string $postUri,
        string $postCid,
        int $postIndex,
    ): array {
        $data = $state->data();
        $cursor = $state->cursor();

        $likes = $this->loadPostLikesAction->handle(
            uri: $postUri,
            cid: $postCid !== '' ? $postCid : null,
            limit: $this->config->interactionPageSize,
            cursor: $cursor->interactionCursor(),
        );

        foreach ($likes->items as $item) {
            if (is_array($item)) {
                $data->recordReaction($postUri, $postCid, BlueskyParserInteractionKind::Likes, $item);
            }
        }

        $nextCursor = $likes->pagination['nextCursor'] ?? null;
        $cursor->rememberPage('interaction:likes', $cursor->interactionCursor(), $nextCursor);
        if (is_string($nextCursor) && $nextCursor !== '') {
            $cursor->setInteractionCursor($nextCursor);
        } else {
            $cursor->setInteractionKind(BlueskyParserInteractionKind::Reposts);
            $cursor->setInteractionCursor(null);
        }

        $state->setProgress($this->interactionProgress($data, $postIndex));

        return $state->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function collectPostReposts(
        BlueskyParserStateDTO $state,
        string $postUri,
        string $postCid,
        int $postIndex,
    ): array {
        $data = $state->data();
        $cursor = $state->cursor();

        $reposts = $this->loadPostRepostsAction->handle(
            uri: $postUri,
            limit: $this->config->interactionPageSize,
            cursor: $cursor->interactionCursor(),
        );

        foreach ($reposts->items as $item) {
            if (is_array($item)) {
                $data->recordReaction($postUri, $postCid, BlueskyParserInteractionKind::Reposts, $item);
            }
        }

        $nextCursor = $reposts->pagination['nextCursor'] ?? null;
        $cursor->rememberPage('interaction:reposts', $cursor->interactionCursor(), $nextCursor);
        if (is_string($nextCursor) && $nextCursor !== '') {
            $cursor->setInteractionCursor($nextCursor);
        } else {
            $cursor->setInteractionKind(BlueskyParserInteractionKind::Replies);
            $cursor->setInteractionCursor(null);
        }

        $state->setProgress($this->interactionProgress($data, $postIndex));

        return $state->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function collectPostReplies(
        BlueskyParserStateDTO $state,
        string $postUri,
        int $postIndex,
    ): array {
        $cursor = $state->cursor();
        $target = $cursor->replyTarget($postUri);
        $thread = $this->loadPostThreadAction->handle($target, $this->config->threadDepth, 0);
        if ($thread->root === null || ($thread->root['uri'] ?? '') !== $target) {
            throw new RuntimeException('Bluesky reply thread is unavailable.');
        }
        $seen = [];
        $frontier = $this->replyFrontier([$thread->root], $seen);
        $state->data()->recordReceivedReplies($postUri, $this->flattenReplies($thread->replies));
        if (! $cursor->advanceReplyFrontier($target, $frontier)) {
            return $state->toArray();
        }

        return $this->moveToNextInteractionPost($state, $postIndex);
    }

    /**
     * @return array<string, mixed>
     */
    private function moveToNextInteractionPost(BlueskyParserStateDTO $state, int $postIndex): array
    {
        $data = $state->data();
        $cursor = $state->cursor();

        $cursor->resetInteraction($postIndex + 1);
        $state->setProgress($this->interactionProgress($data, $postIndex + 1));

        if (($postIndex + 1) >= $data->authoredCount()) {
            $state->setStage(BlueskyParserStage::Finishing);
            $state->setProgress(95);
        }

        return $state->toArray();
    }

    /**
     * @param  array<int, array<string, mixed>>  $nodes
     * @return array<int, array<string, mixed>>
     */
    private function flattenReplies(array $nodes): array
    {
        $items = [];

        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            $children = is_array($node['replies'] ?? null) ? $node['replies'] : [];
            $item = $node;
            $item['replies'] = [];
            $items[] = $item;

            foreach ($this->flattenReplies($children) as $child) {
                $items[] = $child;
            }
        }

        return $items;
    }

    private function replyFrontier(array $nodes, array &$seen): array
    {
        $frontier = [];
        foreach ($nodes as $node) {
            if (! is_array($node) || ! is_string($node['uri'] ?? null) || $node['uri'] === '') {
                throw new RuntimeException('Bluesky reply node is invalid.');
            }
            if (isset($seen[$node['uri']])) {
                throw new RuntimeException('Bluesky reply thread contains a cycle.');
            }
            $seen[$node['uri']] = true;
            $children = is_array($node['replies'] ?? null) ? $node['replies'] : [];
            if ((int) ($node['replyCount'] ?? 0) > count($children)) {
                $frontier[] = $node['uri'];
            }
            $frontier = array_merge($frontier, $this->replyFrontier($children, $seen));
        }

        return array_values(array_unique($frontier));
    }

    private function interactionProgress(BlueskyParserCollectedDataDTO $data, int $processedPosts): int
    {
        $total = $data->authoredCount();

        if ($total <= 0) {
            return 95;
        }

        return min(99, 75 + (int) floor((min($processedPosts, $total) / $total) * 24));
    }
}
