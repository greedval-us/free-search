<?php

namespace Tests\Feature\Controllers;

use App\Models\User;
use App\Modules\Telegram\Analytics\Contracts\TelegramAnalyticsApplicationServiceInterface;
use App\Modules\Telegram\DTO\Request\SearchCommentsQueryDTO;
use App\Modules\Telegram\DTO\Request\SearchMessagesQueryDTO;
use App\Modules\Telegram\DTO\Request\TelegramAnalyticsParamsDTO;
use App\Modules\Telegram\DTO\Request\TelegramParserStartDTO;
use App\Modules\Telegram\DTO\Result\AnalyticsSummaryResultDTO;
use App\Modules\Telegram\DTO\Result\SearchCommentsResultDTO;
use App\Modules\Telegram\DTO\Result\SearchMessagesResultDTO;
use App\Modules\Telegram\DTO\Result\TelegramParserRunStatusDTO;
use App\Modules\Telegram\Parser\Contracts\TelegramParserApplicationServiceInterface;
use App\Modules\Telegram\Search\Contracts\TelegramSearchApplicationServiceInterface;
use App\Modules\Telegram\Support\TelegramConfig;
use App\Support\Activity\RequestLogRunUrlBuilder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Mockery;
use Tests\Feature\Controllers\Concerns\CreatesPaidUser;
use Tests\Feature\Controllers\Concerns\MocksTelegramServices;
use Tests\TestCase;

class TelegramControllerIsolationTest extends TestCase
{
    use CreatesPaidUser;
    use MocksTelegramServices;
    use RefreshDatabase;

    public function test_telegram_page_exposes_the_configured_date_and_search_limits(): void
    {
        config()->set('osint.telegram.parser.custom_range_max_days', 4);
        config()->set('osint.telegram.analytics.custom_range_max_days', 2);
        config()->set('osint.telegram.analytics.period_min_days', 3);
        config()->set('osint.telegram.analytics.period_max_days', 5);
        config()->set('osint.telegram.analytics.score_profiles.custom', ['gifts' => 2]);
        config()->set('osint.telegram.search', [
            'messages_limit_default' => 120, 'messages_limit_max' => 83,
            'comments_limit_default' => 20, 'comments_limit_max' => 7,
        ]);
        app()->forgetInstance(TelegramConfig::class);

        $this->actingAs($this->paidUser())->get(route('telegram'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Telegram')
                ->where('customRangeMaxDays.parser', 4)
                ->where('customRangeMaxDays.analytics', 2)
                ->where('analyticsLimits.periodDays', [3, 5])
                ->where('analyticsLimits.minPeriodDays', 3)
                ->where('analyticsLimits.maxPeriodDays', 5)
                ->where('analyticsLimits.defaultPeriodDays', 5)
                ->where('analyticsLimits.defaultScorePriority', 'balanced')
                ->where('analyticsLimits.scorePriorities', ['balanced', 'reach', 'discussion', 'virality', 'custom'])
                ->where('searchLimits.default', 83)
                ->where('searchLimits.max', 83)
                ->where('searchLimits.commentsMax', 7)
                ->where('searchLimits.commentsDefault', 7));

        $this->getJson(route('telegram.search.messages', ['chatUsername' => 'example', 'limit' => 84]))
            ->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->getJson(route('telegram.search.comments', ['chatUsername' => 'example', 'postId' => 1, 'limit' => 8]))
            ->assertUnprocessable()->assertJsonValidationErrors('limit');
    }

    public function test_comment_replays_distinguish_posts_and_restart_at_the_first_page(): void
    {
        $builder = app(RequestLogRunUrlBuilder::class);
        foreach ([42, 43] as $postId) {
            $url = $builder->build('telegram/search/comments', 'GET', [
                'chatUsername' => 'example', 'postId' => $postId, 'offsetId' => 55, 'limit' => 4,
            ]);

            $this->assertSame("/telegram?tab=search&chatUsername=example&postId={$postId}&limit=4&autorun=1", $url);
        }
    }

    public function test_telegram_search_messages_controller_returns_dto_payload(): void
    {
        $user = User::factory()->create();

        $this->mockTelegramControllerBaseDeps();
        $this->mock(TelegramSearchApplicationServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('messages')
                ->once()
                ->with(Mockery::on(
                    fn (SearchMessagesQueryDTO $query): bool => $query->chatUsername === 'channel'
                        && $query->limit === 7
                        && $query->offsetId === 12
                        && $query->filter['peer'] === '@channel'
                ))
                ->andReturn(new SearchMessagesResultDTO(
                    ok: true,
                    items: [['id' => 100, 'text' => 'hello']],
                    pagination: [
                        'limit' => 7,
                        'offsetId' => 12,
                        'nextOffsetId' => null,
                        'hasMore' => false,
                        'total' => 1,
                    ],
                ));
        });

        $this
            ->actingAs($user)
            ->getJson(route('telegram.search.messages', [
                'chatUsername' => '@channel',
                'q' => 'hello',
                'limit' => 7,
                'offsetId' => 12,
            ]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('items.0.id', 100)
            ->assertJsonPath('pagination.limit', 7);
    }

    public function test_telegram_search_messages_controller_hides_internal_exception_message(): void
    {
        $user = User::factory()->create();

        $this->mockTelegramControllerBaseDeps();
        $this->mock(TelegramSearchApplicationServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('messages')
                ->once()
                ->andThrow(new \RuntimeException('TELEGRAM_API_ID is not set in configuration.', 503));
        });

        $this
            ->actingAs($user)
            ->getJson(route('telegram.search.messages', [
                'chatUsername' => '@channel',
                'q' => 'hello',
            ]))
            ->assertStatus(500)
            ->assertJson([
                'ok' => false,
                'message' => __('errors.api.generic'),
                'code' => 'internal_error',
            ]);
    }

    public function test_telegram_search_messages_controller_passes_public_author_username(): void
    {
        $user = User::factory()->create();

        $this->mockTelegramControllerBaseDeps();
        $this->mock(TelegramSearchApplicationServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('messages')
                ->once()
                ->with(Mockery::on(
                    fn (SearchMessagesQueryDTO $query): bool => $query->chatUsername === 'channel'
                        && ($query->filter['authorUsername'] ?? null) === 'writer'
                        && ! array_key_exists('from_id', $query->filter)
                ))
                ->andReturn(new SearchMessagesResultDTO(
                    ok: true,
                    items: [],
                    pagination: [
                        'limit' => 20,
                        'offsetId' => 0,
                        'nextOffsetId' => null,
                        'hasMore' => false,
                        'total' => 0,
                    ],
                ));
        });

        $this
            ->actingAs($user)
            ->getJson(route('telegram.search.messages', [
                'chatUsername' => '@channel',
                'fromUsername' => '@Writer',
            ]))
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_telegram_search_comments_controller_returns_dto_payload(): void
    {
        $user = User::factory()->create();

        $this->mockTelegramControllerBaseDeps();
        $this->mock(TelegramSearchApplicationServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('comments')
                ->once()
                ->with(Mockery::on(
                    fn (SearchCommentsQueryDTO $query): bool => $query->chatUsername === 'channel'
                        && $query->postId === 42
                        && $query->limit === 5
                ))
                ->andReturn(new SearchCommentsResultDTO([
                    'ok' => true,
                    'items' => [['id' => 501, 'text' => 'comment']],
                ]));
        });

        $this
            ->actingAs($user)
            ->getJson(route('telegram.search.comments', [
                'chatUsername' => '@channel',
                'postId' => 42,
                'limit' => 5,
            ]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('items.0.id', 501);
    }

    public function test_telegram_analytics_summary_controller_uses_range_resolver_and_service(): void
    {
        $user = $this->paidUser();
        $from = Carbon::parse('2026-05-01 00:00:00');
        $to = Carbon::parse('2026-05-07 23:59:59');

        $this->mockTelegramAnalyticsRange($from, $to);
        $this->mock(TelegramAnalyticsApplicationServiceInterface::class, function ($mock) use ($user, $from, $to): void {
            $mock->shouldReceive('buildSummary')
                ->once()
                ->with(
                    $user->id,
                    Mockery::on(
                        fn (TelegramAnalyticsParamsDTO $params): bool => $params->chatUsername === 'channel'
                            && $params->scorePriority === 'reach'
                            && $params->keyword === 'risk'
                    ),
                    $from,
                    $to,
                )
                ->andReturn(new AnalyticsSummaryResultDTO([
                    'chatUsername' => 'channel',
                    'messages' => 15,
                ]));
        });

        $this
            ->actingAs($user)
            ->getJson(route('telegram.analytics.summary', [
                'chatUsername' => '@channel',
                'scorePriority' => 'reach',
                'keyword' => 'risk',
                'snapshotRole' => 'previous',
            ]))
            ->assertOk()
            ->assertJsonPath('data.chatUsername', 'channel')
            ->assertJsonPath('data.messages', 15);
    }

    public function test_telegram_parser_start_controller_passes_authenticated_user_to_service(): void
    {
        $user = $this->paidUser();

        $this->mock(TelegramParserApplicationServiceInterface::class, function ($mock) use ($user): void {
            $mock->shouldReceive('start')
                ->once()
                ->with(Mockery::on(
                    fn (TelegramParserStartDTO $input): bool => $input->userId === $user->id
                        && $input->chatUsername === 'channel'
                        && $input->period === 'week'
                        && $input->keyword === 'risk'
                ))
                ->andReturn(new TelegramParserRunStatusDTO([
                    'ok' => true,
                    'runId' => 'tg-run-1',
                    'status' => 'queued',
                ]));
        });

        $this
            ->actingAs($user)
            ->postJson(route('telegram.parser.start'), [
                'chatUsername' => '@channel',
                'period' => 'week',
                'keyword' => 'risk',
            ])
            ->assertOk()
            ->assertJsonPath('runId', 'tg-run-1')
            ->assertJsonPath('status', 'queued');
    }

    public function test_telegram_parser_status_controller_returns_not_found_for_missing_run(): void
    {
        $user = $this->paidUser();

        $this->mock(TelegramParserApplicationServiceInterface::class, function ($mock) use ($user): void {
            $mock->shouldReceive('status')->once()->with($user->id, 'missing-run')->andReturn(null);
        });

        $this
            ->actingAs($user)
            ->getJson(route('telegram.parser.status', ['runId' => 'missing-run']))
            ->assertNotFound();
    }
}
