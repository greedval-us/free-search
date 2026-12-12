<?php

namespace App\Modules\Bluesky\Parser;

use App\Modules\Bluesky\Actions\Request\LoadActorFollowersAction;
use App\Modules\Bluesky\Actions\Request\LoadActorFollowsAction;
use App\Modules\Bluesky\Actions\Request\LoadAuthorFeedAction;
use App\Modules\Bluesky\DTO\Parser\BlueskyParserStateDTO;
use App\Modules\Bluesky\Enums\BlueskyParserStage;
use App\Modules\Bluesky\Support\BlueskyActorResolver;
use App\Modules\Bluesky\Support\BlueskyModuleConfig;
use App\Modules\ParserSupport\Contracts\ParserRunCollectorInterface;

final class BlueskyParserCollector implements ParserRunCollectorInterface
{
    public function __construct(
        private readonly BlueskyModuleConfig $config,
        private readonly BlueskyActorResolver $actorResolver,
        private readonly LoadAuthorFeedAction $loadAuthorFeedAction,
        private readonly LoadActorFollowersAction $loadActorFollowersAction,
        private readonly LoadActorFollowsAction $loadActorFollowsAction,
        private readonly BlueskyInteractionCollector $interactions,
        private readonly BlueskyParserSnapshotBuilder $snapshotBuilder,
    ) {}

    /**
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     */
    public function advance(array $run): array
    {
        $state = BlueskyParserStateDTO::fromArray($run);

        if (! $state->isRunning()) {
            return $state->toArray();
        }

        return match ($state->stage()) {
            BlueskyParserStage::Profile => $this->advanceProfile($state),
            BlueskyParserStage::Feed => $this->advanceFeed($state),
            BlueskyParserStage::Followers => $this->advanceFollowers($state),
            BlueskyParserStage::Follows => $this->advanceFollows($state),
            BlueskyParserStage::Interactions => $this->interactions->advance($state),
            BlueskyParserStage::Finishing => $this->finish($state),
            default => $state->toArray(),
        };
    }

    /**
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     */
    public function buildResultSnapshot(array $run): array
    {
        $state = BlueskyParserStateDTO::fromArray($run);

        return $this->snapshotBuilder->build($state->actorQuery(), $state->data())->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function advanceProfile(BlueskyParserStateDTO $state): array
    {
        $profile = $this->actorResolver->resolve($state->actorQuery());
        $actorId = (string) ($profile['did'] ?? $profile['handle'] ?? '');

        if ($actorId === '') {
            $state->fail(
                message: __('bluesky.parser.errors.actor_not_found'),
                stage: BlueskyParserStage::Failed,
            );

            return $state->toArray();
        }

        $state->data()->setProfile($profile);
        $state->setStage(BlueskyParserStage::Feed);
        $state->setProgress(5);

        return $state->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function advanceFeed(BlueskyParserStateDTO $state): array
    {
        $data = $state->data();
        $cursor = $state->cursor();
        $actor = $data->actorIdentifier();

        $feed = $this->loadAuthorFeedAction->handle(
            actor: $actor,
            limit: $this->config->feedPageSize,
            cursor: $cursor->feedCursor(),
            filter: 'posts_with_replies',
        );

        $expectedDid = $data->profileDid();

        foreach ($feed->items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $authorDid = (string) ($item['author']['did'] ?? '');
            if ($expectedDid !== '' && $authorDid !== '' && $authorDid !== $expectedDid) {
                continue;
            }

            $uri = (string) ($item['uri'] ?? $item['id'] ?? '');

            if ($uri === '') {
                continue;
            }

            $data->recordFeedItem($item);
        }

        $nextCursor = $feed->pagination['nextCursor'] ?? null;
        $cursor->rememberPage('feed', $cursor->feedCursor(), $nextCursor);
        if (is_string($nextCursor) && $nextCursor !== '') {
            $cursor->setFeedCursor($nextCursor);
            $state->setProgress(min(40, 5 + ($cursor->incrementFeedPage() * 4)));
        } else {
            $cursor->setFeedCursor(null);
            $state->setStage(BlueskyParserStage::Followers);
            $state->setProgress(45);
        }

        return $state->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function advanceFollowers(BlueskyParserStateDTO $state): array
    {
        $data = $state->data();
        $cursor = $state->cursor();
        $actor = $data->actorIdentifier();

        $followers = $this->loadActorFollowersAction->handle(
            actor: $actor,
            limit: $this->config->graphPageSize,
            cursor: $cursor->followersCursor(),
        );

        foreach ($followers->items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $data->recordFollower($item);
        }

        $nextCursor = $followers->pagination['nextCursor'] ?? null;
        $cursor->rememberPage('followers', $cursor->followersCursor(), $nextCursor);
        if (is_string($nextCursor) && $nextCursor !== '') {
            $cursor->setFollowersCursor($nextCursor);
            $state->setProgress(min(55, 45 + ($cursor->incrementFollowersPage() * 2)));
        } else {
            $cursor->setFollowersCursor(null);
            $state->setStage(BlueskyParserStage::Follows);
            $state->setProgress(60);
        }

        return $state->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function advanceFollows(BlueskyParserStateDTO $state): array
    {
        $data = $state->data();
        $cursor = $state->cursor();
        $actor = $data->actorIdentifier();

        $follows = $this->loadActorFollowsAction->handle(
            actor: $actor,
            limit: $this->config->graphPageSize,
            cursor: $cursor->followsCursor(),
        );

        foreach ($follows->items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $data->recordFollow($item);
        }

        $nextCursor = $follows->pagination['nextCursor'] ?? null;
        $cursor->rememberPage('follows', $cursor->followsCursor(), $nextCursor);
        if (is_string($nextCursor) && $nextCursor !== '') {
            $cursor->setFollowsCursor($nextCursor);
            $state->setProgress(min(70, 60 + ($cursor->incrementFollowsPage() * 2)));
        } else {
            $cursor->setFollowsCursor(null);
            $cursor->resetInteraction();
            $state->setStage(BlueskyParserStage::Interactions);
            $state->setProgress(75);
        }

        return $state->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function finish(BlueskyParserStateDTO $state): array
    {
        $state->complete(
            result: $this->snapshotBuilder->build($state->actorQuery(), $state->data())->toArray(),
            stage: BlueskyParserStage::Completed,
        );

        return $state->toArray();
    }
}
