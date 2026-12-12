<?php

namespace Tests\Unit;

use App\Modules\Telegram\Actions\Request\CommentsAction;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CommentsActionTest extends TestCase
{
    public function test_broadcast_comments_use_the_linked_discussion_peer_and_forwarded_root(): void
    {
        $action = app(TestableCommentsAction::class);
        $source = ['id' => 55, 'peer' => ['_' => 'inputPeerChannel', 'channel_id' => 55], 'chat' => ['broadcast' => true]];
        $discussion = ['id' => 77, 'peer' => ['_' => 'inputPeerChannel', 'channel_id' => 77]];

        $thread = $action->thread($source, 5, static fn () => $discussion, function (array $peer, int $postId) use ($source): array {
            $this->assertSame($source['peer'], $peer);
            $this->assertSame(5, $postId);

            return [
                '_' => 'messages.discussionMessage',
                'messages' => [
                    ['_' => 'message', 'id' => 31, 'peer_id' => -1000000000077],
                    ['_' => 'message', 'id' => 30, 'peer_id' => -1000000000077, 'fwd_from' => ['from_id' => -1000000000055, 'channel_post' => 5]],
                ],
            ];
        });

        $this->assertSame(['peer' => $discussion['peer'], 'id' => 30], $thread);
    }

    public function test_broadcast_discussion_content_is_not_requested_until_the_linked_group_is_public(): void
    {
        $action = app(TestableCommentsAction::class);

        $this->expectException(RuntimeException::class);
        $action->thread(
            ['id' => 55, 'peer' => ['_' => 'inputPeerChannel', 'channel_id' => 55], 'chat' => ['broadcast' => true]],
            5,
            static fn () => null,
            fn () => $this->fail('A private discussion must not reach the discussion content RPC.'),
        );
    }

    public function test_broadcast_discussion_root_must_belong_to_the_authorized_group(): void
    {
        $action = app(TestableCommentsAction::class);

        $this->expectException(RuntimeException::class);
        $action->thread(
            ['id' => 55, 'peer' => ['_' => 'inputPeerChannel', 'channel_id' => 55], 'chat' => ['broadcast' => true]],
            5,
            static fn () => ['id' => 77, 'peer' => ['_' => 'inputPeerChannel', 'channel_id' => 77]],
            static fn () => [
                '_' => 'messages.discussionMessage',
                'messages' => [
                    ['_' => 'message', 'id' => 30, 'peer_id' => -1000000000099, 'fwd_from' => ['from_id' => -1000000000055, 'channel_post' => 5]],
                ],
            ],
        );
    }

    public function test_megagroup_replies_use_the_source_without_loading_a_linked_discussion(): void
    {
        $action = app(TestableCommentsAction::class);
        $peer = ['_' => 'inputPeerChannel', 'channel_id' => 55];
        $unexpected = fn () => $this->fail('A megagroup thread should be read in the source group.');

        $this->assertSame(['peer' => $peer, 'id' => 5], $action->thread(
            ['id' => 55, 'peer' => $peer, 'chat' => ['megagroup' => true]],
            5,
            $unexpected,
            $unexpected,
        ));
    }

    public static function malformedPages(): array
    {
        return [
            'missing messages' => [['_' => 'messages.channelMessages']],
            'null messages' => [['_' => 'messages.channelMessages', 'messages' => null]],
            'string messages' => [['_' => 'messages.channelMessages', 'messages' => 'invalid']],
            'associative messages' => [['_' => 'messages.channelMessages', 'messages' => ['post' => ['id' => 1]]]],
            'invalid item' => [['_' => 'messages.channelMessages', 'messages' => ['invalid']]],
            'object item' => [['_' => 'messages.channelMessages', 'messages' => [(object) ['id' => 1, 'peer_id' => -1000000000077]]]],
            'missing item id' => [['_' => 'messages.channelMessages', 'messages' => [['message' => 'invalid']]]],
            'unknown response type' => [['_' => 'unknown', 'messages' => []]],
        ];
    }

    #[DataProvider('malformedPages')]
    public function test_malformed_comments_never_complete_as_an_empty_success(array $response): void
    {
        $action = app(TestableCommentsAction::class);

        $this->expectException(RuntimeException::class);

        $action->page($response);
    }

    public function test_valid_empty_comments_finish_pagination(): void
    {
        $action = app(TestableCommentsAction::class);

        $page = $action->page(['_' => 'messages.channelMessages', 'messages' => [], 'count' => 0]);

        $this->assertSame(['messages' => [], 'next_offset_id' => null, 'has_more' => false, 'total' => 0], $page);
    }

    public function test_short_comments_continue_with_the_source_offset_until_an_empty_page(): void
    {
        $action = app(TestableCommentsAction::class);

        $page = $action->page(['_' => 'messages.channelMessages', 'messages' => [['id' => 5, 'peer_id' => -1000000000077]], 'count' => 1]);

        $this->assertSame(5, $page['next_offset_id']);
        $this->assertTrue($page['has_more']);
    }

    public function test_pagination_uses_the_lowest_id_and_preserves_the_last_reported_total_until_an_empty_page(): void
    {
        $action = app(TestableCommentsAction::class);
        $comments = array_map(static fn (int $id): array => ['id' => $id, 'peer_id' => -1000000000077], [9, 4, 6, 2]);
        $offsets = [];

        $result = $action->pages(function (array $parameters) use ($comments, &$offsets): array {
            $offsets[] = $parameters['offset_id'];

            return match ($parameters['offset_id']) {
                10 => ['_' => 'messages.messagesSlice', 'messages' => array_slice($comments, 0, 3), 'count' => 4],
                4 => ['_' => 'messages.channelMessages', 'messages' => array_slice($comments, 3)],
                2 => ['_' => 'messages.messages', 'messages' => []],
            };
        }, 10, 5);

        $this->assertSame([10, 4, 2], $offsets);
        $this->assertSame(['messages' => $comments, 'next_offset_id' => null, 'has_more' => false, 'total' => 4], $result);
    }

    public function test_repeated_comment_offsets_cannot_create_endless_pagination(): void
    {
        $action = app(TestableCommentsAction::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Telegram comment pagination did not advance.');

        $action->page(['_' => 'messages.channelMessages', 'messages' => [['id' => 5, 'peer_id' => -1000000000077]]], 5);
    }

    public function test_replies_from_another_peer_are_rejected(): void
    {
        $action = app(TestableCommentsAction::class);

        $this->expectException(RuntimeException::class);
        $action->page(['_' => 'messages.channelMessages', 'messages' => [['id' => 5, 'peer_id' => -1000000000099]]]);
    }
}

class TestableCommentsAction extends CommentsAction
{
    public function thread(array $source, int $postId, Closure $resolveDiscussion, Closure $getDiscussionMessage): array
    {
        return $this->resolveThread($source, $postId, $resolveDiscussion, $getDiscussionMessage);
    }

    public function page(array $response, int $offset = 0): array
    {
        return $this->pages(static fn (array $parameters): array => $response, $offset, 1);
    }

    public function pages(Closure $request, int $offset, int $maxPages): array
    {
        $peer = ['_' => 'inputPeerChannel', 'channel_id' => 77];

        return $this->loadComments($request, $peer, 1, 20, $maxPages, $offset, 0);
    }
}
