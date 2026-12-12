<?php

namespace Tests\Feature\Controllers;

use App\Exceptions\PublicException;
use App\Models\User;
use App\Modules\Bluesky\Analytics\Contracts\BlueskyAnalyticsApplicationServiceInterface;
use App\Modules\Bluesky\Core\Contracts\BlueskyGatewayInterface;
use App\Modules\Bluesky\DTO\Request\BlueskyAnalyticsQueryDTO;
use App\Modules\Bluesky\DTO\Request\BlueskyParserStartDTO;
use App\Modules\Bluesky\DTO\Request\BlueskySearchQueryDTO;
use App\Modules\Bluesky\DTO\Result\BlueskyActorListResultDTO;
use App\Modules\Bluesky\DTO\Result\BlueskyAnalyticsResultDTO;
use App\Modules\Bluesky\DTO\Result\BlueskyParserRunStatusDTO;
use App\Modules\Bluesky\DTO\Result\BlueskySearchResultDTO;
use App\Modules\Bluesky\DTO\Result\BlueskyThreadResultDTO;
use App\Modules\Bluesky\Parser\Contracts\BlueskyParserApplicationServiceInterface;
use App\Modules\Bluesky\Search\Contracts\BlueskySearchApplicationServiceInterface;
use App\Modules\Bluesky\Support\BlueskyModuleConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Mockery;
use Tests\Feature\Concerns\CreatesSubscribedUser;
use Tests\TestCase;

class BlueskyControllerIsolationTest extends TestCase
{
    use CreatesSubscribedUser;
    use RefreshDatabase;

    public function test_bluesky_page_and_validation_use_the_same_limits(): void
    {
        config()->set('osint.bluesky', [
            'search_limit_default' => 10, 'search_limit_max' => 4,
            'default_type' => 'all', 'default_sort' => 'top',
        ]);
        app()->forgetInstance(BlueskyModuleConfig::class);
        $gateway = $this->mock(BlueskyGatewayInterface::class);
        $gateway->shouldReceive('searchPosts')->once()
            ->with(['q' => 'news', 'limit' => 4, 'sort' => 'top'])
            ->andReturn(['posts' => []]);
        $gateway->shouldReceive('searchActors')->once()
            ->with(['q' => 'news', 'limit' => 4])
            ->andReturn(['actors' => []]);

        $this->actingAs($this->createSubscribedUser())->get(route('bluesky'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Bluesky')
                ->where('searchLimits.default', 4)
                ->where('searchLimits.max', 4)
                ->where('searchDefaults.type', 'all')
                ->where('searchDefaults.sort', 'top'));

        $this->getJson(route('bluesky.search.index', ['q' => 'news']))
            ->assertOk()->assertJsonPath('data.meta.type', 'all');
        $this->getJson(route('bluesky.search.index', ['q' => 'news', 'limit' => 5]))
            ->assertUnprocessable()->assertJsonValidationErrors('limit');
    }

    public function test_actor_endpoints_enforce_the_configured_default_and_maximum(): void
    {
        config()->set('osint.bluesky', ['search_limit_default' => 9, 'search_limit_max' => 4]);
        app()->forgetInstance(BlueskyModuleConfig::class);
        $this->actingAs(User::factory()->create());
        $actor = 'example.bsky.social';
        $gateway = $this->mock(BlueskyGatewayInterface::class);
        $gateway->shouldReceive('getAuthorFeed')->once()->with($actor, 4, null, null)->andReturn(['feed' => []]);
        $gateway->shouldReceive('getFollowers')->once()->with($actor, 4, null)->andReturn(['followers' => []]);
        $gateway->shouldReceive('getFollows')->once()->with($actor, 4, null)->andReturn(['follows' => []]);

        foreach (['feed', 'followers', 'follows'] as $action) {
            $this->getJson(route('bluesky.actors.'.$action, ['actor' => $actor]))
                ->assertOk()->assertJsonPath('data.pagination.limit', 4);
            $this->getJson(route('bluesky.actors.'.$action, ['actor' => $actor, 'limit' => 5]))
                ->assertUnprocessable()->assertJsonValidationErrors('limit');
        }

        $config = BlueskyModuleConfig::fromArray(['search_limit_default' => 200, 'search_limit_max' => 300]);
        $this->assertSame(100, $config->searchLimitMax());
        $this->assertSame(100, $config->searchLimitDefault());
    }

    public function test_invalid_bluesky_search_defaults_fall_back_to_latest_posts(): void
    {
        $config = BlueskyModuleConfig::fromArray(['default_type' => 'invalid', 'default_sort' => 'invalid']);
        $this->assertSame('posts', $config->defaultType());
        $this->assertSame('latest', $config->defaultSort());
    }

    public function test_bluesky_combined_search_forwards_separate_cursors_and_rejects_ambiguous_requests(): void
    {
        $gateway = $this->mock(BlueskyGatewayInterface::class);
        $gateway->shouldReceive('searchPosts')->once()
            ->with(['q' => 'news', 'limit' => 1, 'cursor' => 'p2', 'sort' => 'latest'])
            ->andReturn(['posts' => []]);
        $gateway->shouldReceive('searchActors')->once()
            ->with(['q' => 'news', 'limit' => 1, 'cursor' => 'a2'])
            ->andReturn(['actors' => [], 'cursor' => 'a3']);
        $query = [
            'q' => 'news', 'type' => 'all', 'limit' => 1, 'sort' => 'latest',
            'postsCursor' => 'p2', 'actorsCursor' => 'a2',
        ];

        $this->actingAs(User::factory()->create())->getJson(route('bluesky.search.index', $query))
            ->assertOk()
            ->assertJsonPath('data.pagination.posts.hasMore', false)
            ->assertJsonPath('data.pagination.actors.nextCursor', 'a3');

        $this->getJson(route('bluesky.search.index', [...$query, 'cursor' => 'shared']))
            ->assertUnprocessable()->assertJsonValidationErrors('cursor');
    }

    public function test_bluesky_search_controller_returns_service_payload(): void
    {
        $user = User::factory()->create();

        $this->mock(BlueskySearchApplicationServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->with(Mockery::on(
                    fn (BlueskySearchQueryDTO $query): bool => $query->query === 'osint'
                        && $query->type === 'posts'
                        && $query->limit === 5
                        && $query->cursor === 'cursor-1'
                        && $query->sort === 'latest'
                        && $query->language === 'en'
                        && $query->author === 'analyst'
                        && $query->mentions === 'did:plc:friend'
                        && $query->domain === 'example.org'
                        && $query->url === 'https://example.org/report'
                        && $query->tag === 'investigation'
                        && $query->since === '2026-06-01T00:00'
                        && $query->until === '2026-06-02T23:59'
                ))
                ->andReturn(new BlueskySearchResultDTO(
                    posts: [[
                        'id' => 'at://did:plc:alpha/app.bsky.feed.post/3lt1',
                        'text' => 'OSINT on Bluesky',
                    ]],
                    actors: [],
                    meta: [
                        'query' => 'osint',
                        'type' => 'posts',
                        'limit' => 5,
                        'sort' => 'latest',
                    ],
                    pagination: [
                        'cursor' => 'cursor-1',
                        'posts' => [
                            'nextCursor' => 'cursor-2',
                            'hasMore' => true,
                        ],
                        'actors' => [
                            'nextCursor' => null,
                            'hasMore' => false,
                        ],
                    ],
                ));
        });

        $this
            ->actingAs($user)
            ->getJson(route('bluesky.search.index', [
                'q' => 'osint',
                'type' => 'posts',
                'limit' => 5,
                'cursor' => 'cursor-1',
                'sort' => 'latest',
                'language' => 'en',
                'author' => 'analyst',
                'mentions' => '@did:plc:friend',
                'domain' => 'Example.org',
                'url' => 'https://example.org/report',
                'tag' => '#investigation',
                'since' => '2026-06-01T00:00',
                'until' => '2026-06-02T23:59',
            ]))
            ->assertOk()
            ->assertJsonPath('data.posts.0.id', 'at://did:plc:alpha/app.bsky.feed.post/3lt1')
            ->assertJsonPath('data.pagination.posts.nextCursor', 'cursor-2');
    }

    public function test_bluesky_search_controller_maps_public_exception_to_json_error(): void
    {
        $user = User::factory()->create();

        $this->mock(BlueskySearchApplicationServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->andThrow(new PublicException('Bluesky rate limit exceeded.', 429, 'test_public_error'));
        });

        $this
            ->actingAs($user)
            ->getJson(route('bluesky.search.index', ['q' => 'osint']))
            ->assertTooManyRequests()
            ->assertJson([
                'ok' => false,
                'message' => 'Bluesky rate limit exceeded.',
                'code' => 'test_public_error',
            ]);
    }

    public function test_bluesky_likes_controller_returns_service_payload(): void
    {
        $user = User::factory()->create();

        $this->mock(BlueskySearchApplicationServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('likes')
                ->once()
                ->with('at://did:plc:alpha/app.bsky.feed.post/3lt1', 'cid-1', 10, null)
                ->andReturn(new BlueskyActorListResultDTO(
                    items: [[
                        'actor' => [
                            'did' => 'did:plc:fan',
                            'handle' => 'fan.bsky.social',
                        ],
                        'createdAt' => '2026-06-03T10:00:00Z',
                        'indexedAt' => '2026-06-03T10:00:01Z',
                    ]],
                    pagination: [
                        'limit' => 10,
                        'cursor' => null,
                        'nextCursor' => null,
                        'hasMore' => false,
                    ],
                    meta: [
                        'uri' => 'at://did:plc:alpha/app.bsky.feed.post/3lt1',
                        'kind' => 'likes',
                    ],
                ));
        });

        $this
            ->actingAs($user)
            ->getJson(route('bluesky.posts.likes', [
                'uri' => 'at://did:plc:alpha/app.bsky.feed.post/3lt1',
                'cid' => 'cid-1',
                'limit' => 10,
            ]))
            ->assertOk()
            ->assertJsonPath('data.items.0.actor.handle', 'fan.bsky.social');
    }

    public function test_bluesky_reposts_controller_returns_service_payload(): void
    {
        $user = User::factory()->create();

        $this->mock(BlueskySearchApplicationServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('reposts')
                ->once()
                ->with('at://did:plc:alpha/app.bsky.feed.post/3lt1', 10, null)
                ->andReturn(new BlueskyActorListResultDTO(
                    items: [[
                        'actor' => [
                            'did' => 'did:plc:boost',
                            'handle' => 'booster.bsky.social',
                        ],
                        'createdAt' => '',
                        'indexedAt' => '',
                    ]],
                    pagination: [
                        'limit' => 10,
                        'cursor' => null,
                        'nextCursor' => null,
                        'hasMore' => false,
                    ],
                    meta: [
                        'uri' => 'at://did:plc:alpha/app.bsky.feed.post/3lt1',
                        'kind' => 'reposts',
                    ],
                ));
        });

        $this
            ->actingAs($user)
            ->getJson(route('bluesky.posts.reposts', [
                'uri' => 'at://did:plc:alpha/app.bsky.feed.post/3lt1',
                'limit' => 10,
            ]))
            ->assertOk()
            ->assertJsonPath('data.items.0.actor.handle', 'booster.bsky.social');
    }

    public function test_bluesky_thread_controller_returns_service_payload(): void
    {
        $user = User::factory()->create();

        $this->mock(BlueskySearchApplicationServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('thread')
                ->once()
                ->with('at://did:plc:alpha/app.bsky.feed.post/3lt1', 4, 3)
                ->andReturn(new BlueskyThreadResultDTO(
                    root: [
                        'id' => 'at://did:plc:alpha/app.bsky.feed.post/3lt1',
                        'text' => 'Root post',
                        'replies' => [],
                    ],
                    ancestors: [[
                        'id' => 'at://did:plc:parent/app.bsky.feed.post/1',
                        'text' => 'Parent post',
                    ]],
                    replies: [[
                        'id' => 'at://did:plc:reply/app.bsky.feed.post/2',
                        'text' => 'Reply post',
                        'replies' => [],
                    ]],
                    meta: [
                        'uri' => 'at://did:plc:alpha/app.bsky.feed.post/3lt1',
                        'depth' => 4,
                        'parentHeight' => 3,
                    ],
                ));
        });

        $this
            ->actingAs($user)
            ->getJson(route('bluesky.posts.thread', [
                'uri' => 'at://did:plc:alpha/app.bsky.feed.post/3lt1',
                'depth' => 4,
                'parentHeight' => 3,
            ]))
            ->assertOk()
            ->assertJsonPath('data.ancestors.0.id', 'at://did:plc:parent/app.bsky.feed.post/1')
            ->assertJsonPath('data.replies.0.id', 'at://did:plc:reply/app.bsky.feed.post/2');
    }

    public function test_bluesky_analytics_controller_returns_summary_payload(): void
    {
        $user = $this->createSubscribedUser();

        $this->mock(BlueskyAnalyticsApplicationServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('summary')
                ->once()
                ->with(Mockery::on(
                    fn (BlueskyAnalyticsQueryDTO $query): bool => $query->mode === 'hashtag'
                        && $query->target === 'osint'
                        && $query->limit === 10
                        && $query->pages === 3
                        && $query->dateFrom === '2026-06-01'
                        && $query->dateTo === '2026-06-03'
                        && $query->resolve === true
                ))
                ->andReturn(new BlueskyAnalyticsResultDTO(
                    profile: [
                        'id' => 'osint',
                        'name' => 'osint',
                        'url' => 'https://bsky.app/search?q=%23osint',
                        'history' => [],
                    ],
                    meta: [
                        'mode' => 'hashtag',
                        'target' => 'osint',
                        'resolvedTarget' => '#osint',
                        'pagesRequested' => 3,
                        'pagesLoaded' => 2,
                        'sampledPosts' => 12,
                    ],
                    summary: [
                        'postsCount' => 12,
                        'uniqueAuthorsCount' => 5,
                        'uniqueLanguagesCount' => 2,
                        'postsWithMediaCount' => 4,
                        'postsWithLinksCount' => 6,
                        'replyPostsCount' => 1,
                        'totalReplies' => 10,
                        'totalReposts' => 22,
                        'totalLikes' => 31,
                        'totalQuotes' => 7,
                    ],
                    timeline: [],
                    topDomains: [],
                    topTags: [],
                    topAuthors: [],
                    topMentions: [],
                    topLanguages: [],
                    topPosts: [],
                ));
        });

        $this
            ->actingAs($user)
            ->getJson(route('bluesky.analytics.summary', [
                'mode' => 'hashtag',
                'target' => 'osint',
                'limit' => 10,
                'pages' => 3,
                'dateFrom' => '2026-06-01',
                'dateTo' => '2026-06-03',
                'resolve' => true,
            ]))
            ->assertOk()
            ->assertJsonPath('data.meta.resolvedTarget', '#osint')
            ->assertJsonPath('data.summary.totalLikes', 31);
    }

    public function test_bluesky_parser_start_controller_passes_authenticated_user_to_service(): void
    {
        $user = $this->createSubscribedUser();

        $this->mock(BlueskyParserApplicationServiceInterface::class, function ($mock) use ($user): void {
            $mock->shouldReceive('start')
                ->once()
                ->with(Mockery::on(
                    fn (BlueskyParserStartDTO $input): bool => $input->userId === $user->id
                        && $input->actor === 'analyst.bsky.social'
                ))
                ->andReturn(new BlueskyParserRunStatusDTO([
                    'ok' => true,
                    'runId' => 'bsky-run-1',
                    'status' => 'queued',
                ]));
        });

        $this
            ->actingAs($user)
            ->postJson(route('bluesky.parser.start'), ['actor' => '@analyst.bsky.social'])
            ->assertOk()
            ->assertJsonPath('runId', 'bsky-run-1')
            ->assertJsonPath('status', 'queued');
    }

    public function test_bluesky_parser_status_controller_returns_not_found_for_missing_run(): void
    {
        $user = $this->createSubscribedUser();

        $this->mock(BlueskyParserApplicationServiceInterface::class, function ($mock) use ($user): void {
            $mock->shouldReceive('status')->once()->with($user->id, 'missing-run')->andReturn(null);
        });

        $this
            ->actingAs($user)
            ->getJson(route('bluesky.parser.status', ['runId' => 'missing-run']))
            ->assertNotFound();
    }

    public function test_bluesky_analytics_report_renders_html_response(): void
    {
        $user = $this->createSubscribedUser();

        $this->mock(BlueskyAnalyticsApplicationServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('summary')
                ->once()
                ->andReturn(new BlueskyAnalyticsResultDTO(
                    profile: null,
                    meta: [
                        'mode' => 'account',
                        'target' => 'analyst.bsky.social',
                        'resolvedTarget' => 'analyst.bsky.social',
                        'pagesRequested' => 3,
                        'pagesLoaded' => 1,
                        'sampledPosts' => 4,
                    ],
                    summary: [
                        'postsCount' => 4,
                        'uniqueAuthorsCount' => 1,
                        'uniqueLanguagesCount' => 1,
                        'postsWithMediaCount' => 0,
                        'postsWithLinksCount' => 1,
                        'replyPostsCount' => 0,
                        'totalReplies' => 2,
                        'totalReposts' => 3,
                        'totalLikes' => 5,
                        'totalQuotes' => 1,
                    ],
                    timeline: [],
                    topDomains: [],
                    topTags: [],
                    topAuthors: [],
                    topMentions: [],
                    topLanguages: [],
                    topPosts: [],
                ));
        });

        $this
            ->actingAs($user)
            ->getJson(route('bluesky.analytics.summary', ['mode' => 'account', 'target' => 'analyst.bsky.social']))
            ->assertOk();

        $this
            ->get(route('bluesky.analytics.report', [
                'mode' => 'account',
                'target' => 'analyst.bsky.social',
                'locale' => 'en',
            ]))
            ->assertOk()
            ->assertSee('Bluesky Analytics Report');
    }
}
