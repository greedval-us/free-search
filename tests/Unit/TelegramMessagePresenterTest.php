<?php

namespace Tests\Unit;

use App\Modules\Telegram\DTO\Response\Messages\MessageDTO;
use App\Modules\Telegram\Presenters\TelegramMessagePresenter;
use PHPUnit\Framework\TestCase;

final class TelegramMessagePresenterTest extends TestCase
{
    public function test_reaction_senders_and_gifts_keep_separate_ordered_unique_ids(): void
    {
        $emoji = ['_' => 'reactionEmoji', 'emoticon' => '👍'];
        $custom = ['_' => 'reactionCustomEmoji', 'document_id' => 123];
        $message = new MessageDTO([
            'id' => 42,
            'from_id' => ['channel_id' => 15],
            'message' => "text\xff",
            'reactions' => [
                'results' => [
                    ['reaction' => $emoji, 'count' => 4],
                    ['reaction' => $custom, 'count' => 2],
                ],
                'recent_reactions' => [
                    ['reaction' => $emoji, 'peer_id' => ['user_id' => 2]],
                    ['reaction' => $custom, 'actor_id' => '3'],
                ],
                'top_reactors' => [['reaction' => $emoji, 'user_id' => 2]],
                'recent_reactors' => [['reaction' => $emoji, 'sender_id' => 4]],
            ],
            'action' => ['_' => 'messageActionStarGift', 'from_id' => ['user_id' => 5]],
            'media' => ['items' => [
                ['_' => 'messageActionStarGift', 'peer_id' => 6],
                ['_' => 'messageActionStarGift', 'peer_id' => 5],
            ]],
        ]);
        $presenter = new TelegramMessagePresenter;
        [$item] = $presenter->presentMessages([$message], 'example');

        $this->assertSame('text', $item['message']);
        $this->assertSame(15, $item['authorId']);
        $this->assertSame('https://telegram.me/example/42', $item['telegramUrl']);
        $this->assertSame(['emoji:'.md5('👍'), 'document:123'], array_column($item['reactions'], 'key'));
        $this->assertSame([[2, 4], [3]], array_column($item['reactions'], 'senderIds'));
        $this->assertSame([2, 3, 4], $item['reactionSenderIds']);
        $this->assertSame(['messageActionStarGift'], $item['gifts']['types']);
        $this->assertSame([5, 6], $item['gifts']['senderIds']);
        $this->assertSame([5, 6], $item['gifts']['entries'][0]['senderIds']);
        $this->assertSame(42, $presenter->resolveNextOffsetId([$message]));
    }

    public function test_sender_ids_are_retained_even_without_reaction_counts(): void
    {
        $message = new MessageDTO(['reactions' => [
            'recent_reactions' => [['reaction' => '👍', 'user_id' => 5]],
        ]]);
        [$item] = (new TelegramMessagePresenter)->presentMessages([$message], 'example');
        $this->assertSame([], $item['reactions']);
        $this->assertSame([5], $item['reactionSenderIds']);
        $this->assertFalse($item['gifts']['hasGift']);
    }
}
