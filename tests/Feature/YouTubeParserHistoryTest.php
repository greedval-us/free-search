<?php

namespace Tests\Feature;

use App\Models\ParserRun;
use App\Models\User;
use App\Modules\YouTube\Parser\YouTubeParserApplicationService;
use App\Modules\YouTube\Parser\YouTubeParserRunStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Controllers\Concerns\CreatesPaidUser;
use Tests\TestCase;

class YouTubeParserHistoryTest extends TestCase
{
    use CreatesPaidUser;
    use RefreshDatabase;

    public function test_history_uses_a_small_private_projection_and_suppresses_missing_file_links(): void
    {
        Storage::fake('private');
        $user = $this->paidUser();
        $store = app(YouTubeParserRunStore::class);
        $run = $store->create($user->id, ['videoId' => 'old-id', 'private' => 'not-in-history']);
        $store->mutate($user->id, $run['runId'], static fn (array $state): array => [
            ...$state,
            'status' => 'completed',
            'stats' => ['processedComments' => 2, 'internal' => 32],
            'result' => ['videoId' => 'new-id', 'commentsIndex' => [['text' => 'private text']]],
        ]);
        $metadata = ParserRun::query()->sole();
        $this->assertSame(['videoId' => 'old-id'], $metadata->history_summary['context']);
        $this->assertSame(['videoId' => 'new-id'], $metadata->history_summary['result']);
        $this->assertSame(['processedComments' => 2], $metadata->history_summary['stats']);
        $this->assertArrayNotHasKey('history_summary', $metadata->toArray());
        $this->assertStringNotContainsString('new-id', $metadata->getRawOriginal('history_summary'));

        $historyStore = $this->createPartialMock(YouTubeParserRunStore::class, ['get']);
        $historyStore->expects($this->never())->method('get');
        app()->instance(YouTubeParserRunStore::class, $historyStore);
        $service = app(YouTubeParserApplicationService::class);
        $row = $service->history($user->id)[0];
        $this->assertSame('new-id', $row['videoId']);
        $this->assertSame(2, $row['processedComments']);
        $this->assertTrue($row['downloadable']);

        Storage::disk('private')->delete($metadata->file_path);
        $row = $service->history($user->id)[0];
        $this->assertFalse($row['downloadable']);
        $this->assertNull($row['downloadUrl']);
        $this->assertNull($row['downloadJsonUrl']);
    }

    public function test_pre_migration_history_uses_the_original_checkpoint_without_rewriting_it(): void
    {
        Storage::fake('private');
        $user = $this->paidUser();
        $store = app(YouTubeParserRunStore::class);
        $run = $store->create($user->id, ['videoId' => 'legacy-video']);
        ParserRun::query()->sole()->update(['history_summary' => null]);

        $row = app(YouTubeParserApplicationService::class)->history($user->id)[0];
        $this->assertSame('legacy-video', $row['videoId']);
        $this->assertSame($run, $store->get($user->id, $run['runId']));
        $this->assertNull(ParserRun::query()->sole()->history_summary);
    }

    public function test_history_endpoint_returns_current_users_recent_youtube_exports(): void
    {
        Storage::fake('private');

        config()->set('osint.parser_runs.retention_days', 7);
        config()->set('osint.parser_runs.history_limit', 20);

        $user = $this->paidUser();
        $otherUser = User::factory()->create();
        $store = app(YouTubeParserRunStore::class);

        $ownRun = $store->create($user->id, [
            'videoId' => 'video-123',
        ]);

        $store->mutate($user->id, $ownRun['runId'], function (array $run): array {
            $run['status'] = 'completed';
            $run['stage'] = 'completed';
            $run['progress'] = 100;
            $run['stats']['processedComments'] = 11;
            $run['stats']['processedReplies'] = 5;
            $run['result'] = [
                'videoId' => 'video-123',
                'comments' => [],
                'replies' => [],
            ];

            return $run;
        });

        $foreignRun = $store->create($otherUser->id, [
            'videoId' => 'hidden-video',
        ]);

        $store->mutate($otherUser->id, $foreignRun['runId'], function (array $run): array {
            $run['status'] = 'completed';
            $run['stage'] = 'completed';
            $run['progress'] = 100;
            $run['result'] = [
                'videoId' => 'hidden-video',
                'comments' => [],
                'replies' => [],
            ];

            return $run;
        });

        $this->actingAs($user)
            ->getJson(route('youtube.parser.history'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('retentionDays', 7)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.runId', $ownRun['runId'])
            ->assertJsonPath('items.0.videoId', 'video-123')
            ->assertJsonPath('items.0.downloadable', true)
            ->assertJsonPath('items.0.processedComments', 11)
            ->assertJsonPath('items.0.processedReplies', 5);
    }
}
