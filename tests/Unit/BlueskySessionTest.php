<?php

namespace Tests\Unit;

use App\Exceptions\Public\ExternalServiceUnavailableException;
use App\Exceptions\Public\IntegrationMisconfiguredException;
use App\Exceptions\PublicException;
use App\Modules\Bluesky\Core\Contracts\BlueskyGatewayInterface;
use App\Modules\Bluesky\Support\BlueskyApiConfig;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BlueskySessionTest extends TestCase
{
    private const PDS = 'https://bluesky.test';

    private const LOGIN = self::PDS.'/xrpc/com.atproto.server.createSession';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->configureClient();
    }

    public function test_successful_authentication_is_reused_only_within_a_client_instance(): void
    {
        Http::fake([
            self::LOGIN => Http::sequence()->push(['accessJwt' => ' first '])->push(['accessJwt' => 'second']),
            self::PDS.'/xrpc/app.bsky.feed.searchPosts*' => Http::response(['posts' => []]),
        ]);

        $client = app(BlueskyGatewayInterface::class);
        $this->assertSame(['posts' => []], $client->searchPosts(['q' => 'one']));
        $client->searchPosts(['q' => 'two']);
        app(BlueskyGatewayInterface::class)->searchPosts(['q' => 'three']);

        $login = static fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === self::LOGIN && ! $request->hasHeader('Authorization')
            && $request->data() === ['identifier' => 'example.test', 'password' => 'synthetic-password'];
        Http::assertSentInOrder([
            $login,
            static fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer first'),
            static fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer first'),
            $login,
            static fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer second'),
        ]);
    }

    public function test_failed_sessions_are_not_cached_and_request_errors_keep_their_own_codes(): void
    {
        Http::fake([
            self::LOGIN => Http::sequence()->push([], 401)->push(['accessJwt' => ' '])->push(['accessJwt' => 'token']),
            self::PDS.'/xrpc/app.bsky.feed.searchPosts*' => Http::response([], 429),
        ]);
        $client = app(BlueskyGatewayInterface::class);

        foreach ([
            'bluesky_authentication_failed' => 401,
            'bluesky_missing_access_token' => 503,
            'bluesky_rate_limited' => 429,
        ] as $code => $status) {
            try {
                $client->searchPosts(['q' => 'test']);
                $this->fail('A failed response must raise a public error.');
            } catch (PublicException $exception) {
                $this->assertSame($code, $exception->errorCode());
                $this->assertSame($status, $exception->status());
            }
        }
        Http::assertSentCount(4);
    }

    public function test_session_connection_failure_keeps_its_distinct_public_error(): void
    {
        Http::fake([self::LOGIN => Http::failedConnection()]);

        try {
            app(BlueskyGatewayInterface::class)->searchPosts(['q' => 'test']);
            $this->fail('Authentication must fail before querying posts.');
        } catch (ExternalServiceUnavailableException $exception) {
            $this->assertSame('bluesky_session_unavailable', $exception->errorCode());
        }
    }

    public static function invalidConfigurations(): array
    {
        return [
            'identifier' => [['identifier' => ''], 'bluesky_not_configured'],
            'password' => [['app_password' => ''], 'bluesky_not_configured'],
            'PDS URL' => [['pds_url' => 'no-host'], 'bluesky_invalid_base_url'],
        ];
    }

    #[DataProvider('invalidConfigurations')]
    public function test_invalid_configuration_is_rejected_before_authentication(array $options, string $code): void
    {
        Http::fake();
        $this->configureClient($options);

        try {
            app(BlueskyGatewayInterface::class)->searchPosts(['q' => 'test']);
            $this->fail('Invalid settings must not result in an HTTP request.');
        } catch (IntegrationMisconfiguredException $exception) {
            $this->assertSame($code, $exception->errorCode());
        }
        Http::assertNothingSent();
    }

    private function configureClient(array $options = []): void
    {
        $this->app->instance(BlueskyApiConfig::class, BlueskyApiConfig::fromArray($options + [
            'identifier' => 'example.test', 'app_password' => 'synthetic-password',
            'pds_url' => self::PDS, 'retry_attempts' => 1,
        ]));
    }
}
