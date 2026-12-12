<?php

namespace Tests\Feature;

use App\Modules\YouTube\Core\Contracts\YouTubeGatewayInterface;
use App\Modules\YouTube\Parser\YouTubeParserRunStore;
use App\Modules\YouTube\Support\YouTubeModuleConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Controllers\Concerns\CreatesPaidUser;
use Tests\TestCase;

class YouTubeParserReliabilityTest extends TestCase
{
    use CreatesPaidUser;
    use RefreshDatabase;

    public function test_threads_and_replies_both_obey_the_configured_page_maximum(): void
    {
        Storage::fake('private');
        config()->set('osint.parser_runs.queue.enabled', false);
        config()->set('osint.youtube.parser_comments_limit_max', 6);
        app()->forgetInstance(YouTubeModuleConfig::class);
        $user = $this->paidUser();
        $this->mock(YouTubeGatewayInterface::class, function ($mock): void {
            $mock->shouldReceive('commentThreads')->once()->with(['videoId' => 'pilot-video', 'maxResults' => 6])
                ->andReturn(['items' => [$this->thread('thread-1', 'comment-1', 1)]]);
            $mock->shouldReceive('comments')->once()->with(['parentId' => 'comment-1', 'maxResults' => 6])
                ->andReturn(['items' => [$this->reply('reply-1')]]);
        });
        $run = app(YouTubeParserRunStore::class)->create($user->id, ['videoId' => 'pilot-video']);
        $statusUrl = route('youtube.parser.status', ['runId' => $run['runId']]);
        $this->actingAs($user)->getJson($statusUrl)->assertOk()->assertJsonPath('processedComments', 1);
        $this->travel(3)->seconds();
        $this->getJson($statusUrl)->assertOk()->assertJsonPath('processedReplies', 1);
    }

    public function test_all_comment_and_reply_pages_survive_checkpoints_without_duplicates(): void
    {
        Storage::fake('private');
        $this->freezeTime();
        config()->set('osint.parser_runs.queue.enabled', false);
        $user = $this->paidUser();
        $first = $this->thread('thread-1', 'comment-1', 3, [['id' => 'reply-1', 'snippet' => ['textDisplay' => 'embedded', 'likeCount' => 7, 'publishedAt' => '2026-10-01T00:00:00Z']]]);
        $second = $this->thread('thread-2', 'comment-2', 1);
        $this->mock(YouTubeGatewayInterface::class, function ($mock) use ($first, $second): void {
            $mock->shouldReceive('commentThreads')->once()->with(['videoId' => 'pilot-video', 'maxResults' => 100])
                ->andReturn(['items' => [$first], 'nextPageToken' => 'comments-2']);
            $mock->shouldReceive('commentThreads')->once()->with(['videoId' => 'pilot-video', 'maxResults' => 100, 'pageToken' => 'comments-2'])
                ->andReturn(['items' => [$first, $second]]);
            $mock->shouldReceive('comments')->once()->with(['parentId' => 'comment-1', 'maxResults' => 100])
                ->andReturn(['items' => [$this->reply('reply-1'), $this->reply('reply-2')], 'nextPageToken' => 'replies-2']);
            $mock->shouldReceive('comments')->once()->with(['parentId' => 'comment-1', 'maxResults' => 100, 'pageToken' => 'replies-2'])
                ->andReturn(['items' => [], 'nextPageToken' => 'replies-3']);
            $mock->shouldReceive('comments')->once()->with(['parentId' => 'comment-1', 'maxResults' => 100, 'pageToken' => 'replies-3'])
                ->andReturn(['items' => [$this->reply('reply-3')]]);
            $mock->shouldReceive('comments')->once()->with(['parentId' => 'comment-2', 'maxResults' => 100])
                ->andReturn(['items' => [], 'nextPageToken' => 'replies-2']);
            $mock->shouldReceive('comments')->once()->with(['parentId' => 'comment-2', 'maxResults' => 100, 'pageToken' => 'replies-2'])
                ->andReturn(['items' => [$this->reply('reply-4')]]);
        });
        $run = app(YouTubeParserRunStore::class)->create($user->id, ['videoId' => 'pilot-video']);
        $this->actingAs($user);

        for ($step = 0; $step < 8; $step++) {
            $response = $this->getJson(route('youtube.parser.status', ['runId' => $run['runId']]))->assertOk();
            $this->travel(3)->seconds();
        }

        $response->assertJsonPath('status', 'completed')
            ->assertJsonPath('processedComments', 2)->assertJsonPath('processedReplies', 4);
        $payload = json_decode($this->get(route('youtube.parser.download-json', ['runId' => $run['runId']]))->assertOk()->streamedContent(), true);
        $this->assertSame(['comment-1', 'comment-2'], array_column($payload['commentsIndex'], 'commentId'));
        $this->assertSame(['reply-1', 'reply-2', 'reply-3', 'reply-4'], array_column($payload['repliesIndex'], 'replyId'));
        $reply = $payload['repliesIndex'][0];
        $this->assertSame(7, $reply['likeCount']);
        $this->assertSame('https://youtube.com/@author', $reply['authorChannelUrl']);
        $this->assertSame('2026-10-01T00:00:00Z', $reply['publishedAt']);
        $this->assertSame('2026-10-02T00:00:00Z', $reply['updatedAt']);
    }

    public function test_embedded_reply_without_a_follow_up_page_keeps_its_author_and_edit_date(): void
    {
        Storage::fake('private');
        $user = $this->paidUser();
        $thread = $this->thread('thread', 'comment', 1, [$this->reply('embedded')]);
        $gateway = $this->mock(YouTubeGatewayInterface::class);
        $gateway->shouldReceive('commentThreads')->once()->andReturn(['items' => [$thread]]);
        $gateway->shouldNotReceive('comments');
        $store = app(YouTubeParserRunStore::class);
        $run = $store->create($user->id, ['videoId' => 'pilot-video']);

        $this->actingAs($user)->getJson(route('youtube.parser.status', ['runId' => $run['runId']]))
            ->assertOk()->assertJsonPath('processedReplies', 1);

        $reply = $store->get($user->id, $run['runId'])['data']['repliesIndex'][0];
        $this->assertSame('https://youtube.com/@author', $reply['authorChannelUrl']);
        $this->assertSame('2026-10-02T00:00:00Z', $reply['updatedAt']);
    }

    public function test_repeating_comment_cursor_fails_with_partial_export_instead_of_looping(): void
    {
        Storage::fake('private');
        $this->freezeTime();
        config()->set('osint.parser_runs.queue.enabled', false);
        $user = $this->paidUser();
        $this->mock(YouTubeGatewayInterface::class, function ($mock): void {
            $mock->shouldReceive('commentThreads')->once()->with(['videoId' => 'pilot-video', 'maxResults' => 100])
                ->andReturn(['items' => [$this->thread('thread-1', 'comment-1')], 'nextPageToken' => 'A']);
            $mock->shouldReceive('commentThreads')->once()->with(['videoId' => 'pilot-video', 'maxResults' => 100, 'pageToken' => 'A'])
                ->andReturn(['items' => [], 'nextPageToken' => 'B']);
            $mock->shouldReceive('commentThreads')->once()->with(['videoId' => 'pilot-video', 'maxResults' => 100, 'pageToken' => 'B'])
                ->andReturn(['items' => [], 'nextPageToken' => 'A']);
        });
        $run = app(YouTubeParserRunStore::class)->create($user->id, ['videoId' => 'pilot-video']);
        $this->actingAs($user);

        for ($step = 0; $step < 3; $step++) {
            $response = $this->getJson(route('youtube.parser.status', ['runId' => $run['runId']]))->assertOk();
            $this->travel(3)->seconds();
        }

        $response->assertJsonPath('status', 'failed')->assertJsonPath('processedComments', 1);
        $this->assertNotNull($response->json('downloadJsonUrl'));
        $payload = json_decode($this->get(route('youtube.parser.download-json', ['runId' => $run['runId']]))->assertOk()->streamedContent(), true);
        $this->assertSame(1, $payload['commentsCount']);
        $this->getJson(route('youtube.parser.status', ['runId' => $run['runId']]))->assertJsonPath('status', 'failed');
    }

    public function test_repeating_reply_cursor_cannot_mark_run_as_complete(): void
    {
        Storage::fake('private');
        $this->freezeTime();
        config()->set('osint.parser_runs.queue.enabled', false);
        $user = $this->paidUser();
        $this->mock(YouTubeGatewayInterface::class, function ($mock): void {
            $mock->shouldReceive('commentThreads')->once()->andReturn(['items' => [$this->thread('thread-1', 'comment-1', 5)]]);
            $mock->shouldReceive('comments')->once()->with(['parentId' => 'comment-1', 'maxResults' => 100])
                ->andReturn(['items' => [$this->reply('reply-1')], 'nextPageToken' => 'A']);
            $mock->shouldReceive('comments')->once()->with(['parentId' => 'comment-1', 'maxResults' => 100, 'pageToken' => 'A'])
                ->andReturn(['items' => [], 'nextPageToken' => 'A']);
        });
        $run = app(YouTubeParserRunStore::class)->create($user->id, ['videoId' => 'pilot-video']);
        $this->actingAs($user);

        for ($step = 0; $step < 3; $step++) {
            $response = $this->getJson(route('youtube.parser.status', ['runId' => $run['runId']]))->assertOk();
            $this->travel(3)->seconds();
        }

        $response->assertJsonPath('status', 'failed')->assertJsonPath('processedReplies', 1);
        $this->assertNotNull($response->json('downloadJsonUrl'));
    }

    private function thread(string $threadId, string $commentId, int $replyCount = 0, array $replies = []): array
    {
        return [
            'id' => $threadId,
            'snippet' => ['videoId' => 'pilot-video', 'totalReplyCount' => $replyCount,
                'topLevelComment' => ['id' => $commentId, 'snippet' => ['textDisplay' => $commentId]]],
            'replies' => ['comments' => $replies],
        ];
    }

    private function reply(string $id): array
    {
        return ['id' => $id, 'snippet' => [
            'textDisplay' => $id,
            'authorChannelUrl' => 'https://youtube.com/@author',
            'updatedAt' => '2026-10-02T00:00:00Z',
        ]];
    }

    public static function malformedPages(): array
    {
        return ['comments' => [false], 'replies' => [true]];
    }

    #[DataProvider('malformedPages')]
    public function test_malformed_page_preserves_previous_results_and_fails(bool $replies): void
    {
        Storage::fake('private');
        $this->freezeTime();
        config()->set('osint.parser_runs.queue.enabled', false);
        $user = $this->paidUser();
        $this->mock(YouTubeGatewayInterface::class, function ($mock) use ($replies): void {
            $mock->shouldReceive('commentThreads')->once()->with(['videoId' => 'pilot-video', 'maxResults' => 100])
                ->andReturn($replies
                    ? ['items' => [$this->thread('thread-1', 'comment-1', 1)]]
                    : ['items' => [$this->thread('thread-1', 'comment-1')], 'nextPageToken' => 'A']);
            $mock->shouldReceive($replies ? 'comments' : 'commentThreads')->once()->andReturn(['items' => null]);
        });
        $run = app(YouTubeParserRunStore::class)->create($user->id, ['videoId' => 'pilot-video']);
        $this->actingAs($user);

        $this->getJson(route('youtube.parser.status', ['runId' => $run['runId']]))->assertOk();
        $this->travel(3)->seconds();
        $response = $this->getJson(route('youtube.parser.status', ['runId' => $run['runId']]))->assertOk();

        $response->assertJsonPath('status', 'failed')->assertJsonPath('processedComments', 1);
        $payload = json_decode($this->get(route('youtube.parser.download-json', ['runId' => $run['runId']]))->assertOk()->streamedContent(), true);
        $this->assertSame(['status' => 'failed', 'complete' => false], $payload['collection']);
        $this->assertSame(1, $payload['commentsCount']);
    }
}
