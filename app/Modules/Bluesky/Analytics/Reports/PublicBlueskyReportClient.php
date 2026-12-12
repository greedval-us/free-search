<?php

namespace App\Modules\Bluesky\Analytics\Reports;

use App\Exceptions\Public\ExternalServiceRequestException;
use App\Exceptions\Public\ExternalServiceUnavailableException;
use App\Modules\Bluesky\Analytics\Reports\Contracts\ScheduledBlueskyGatewayInterface;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

final readonly class PublicBlueskyReportClient implements ScheduledBlueskyGatewayInterface
{
    public function __construct(private AnalyticsReportConfig $config) {}

    public function getProfiles(array $actors, CarbonImmutable $deadline): array
    {
        return $this->get('/xrpc/app.bsky.actor.getProfiles', ['actors' => $actors], $deadline);
    }

    public function getAuthorFeed(string $actor, int $limit, ?string $cursor, CarbonImmutable $deadline): array
    {
        return $this->get('/xrpc/app.bsky.feed.getAuthorFeed', array_filter([
            'actor' => $actor, 'limit' => $limit, 'cursor' => $cursor, 'filter' => 'posts_with_replies',
        ], static fn (mixed $value): bool => $value !== null), $deadline);
    }

    private function get(string $endpoint, array $query, CarbonImmutable $deadline): array
    {
        $delay = $this->config->retryDelayMilliseconds();
        try {
            $response = retry(
                $this->config->integer('http.attempts'),
                fn (): Response => $this->request($endpoint, $query, $deadline),
                $delay,
                static fn (Throwable $error): bool => CarbonImmutable::now()->addMilliseconds($delay)->lt($deadline)
                    && ($error instanceof ConnectionException || ($error instanceof RequestException
                        && ($error->response->serverError() || $error->response->status() === 429))),
            );
        } catch (ConnectionException $exception) {
            throw new ExternalServiceUnavailableException('errors.api.bluesky.unavailable', 'bluesky_unavailable', previous: $exception);
        } catch (RequestException $exception) {
            $response = $exception->response;
        }
        if (! $response->successful()) {
            throw new ExternalServiceRequestException('errors.api.bluesky.request_failed', $response->status(), 'bluesky_request_failed');
        }
        $payload = $response->json();
        if (! is_array($payload)) {
            throw new ExternalServiceRequestException('errors.api.bluesky.request_failed', 502, 'bluesky_invalid_response');
        }

        return $payload;
    }

    private function request(string $endpoint, array $query, CarbonImmutable $deadline): Response
    {
        $remaining = CarbonImmutable::now()->diffInSeconds($deadline, false);
        if ($remaining < 1) {
            throw new ExternalServiceUnavailableException('errors.api.bluesky.unavailable', 'bluesky_unavailable');
        }
        $timeout = min($this->config->integer('http.timeout_seconds'), $remaining);

        // Public analytics never follows a submitted account hostname or logs in as a viewer.
        return Http::baseUrl('https://public.api.bsky.app')->acceptJson()->withoutRedirecting()
            ->connectTimeout(min($timeout, $this->config->integer('http.connect_timeout_seconds')))
            ->timeout($timeout)
            ->get($endpoint, $query)
            ->throw();
    }
}
