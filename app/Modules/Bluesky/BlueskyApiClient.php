<?php

namespace App\Modules\Bluesky;

use App\Exceptions\Public\ExternalServiceRequestException;
use App\Exceptions\Public\ExternalServiceUnavailableException;
use App\Modules\Bluesky\Core\Contracts\BlueskyGatewayInterface;
use App\Modules\Bluesky\Support\BlueskyApiConfig;
use App\Support\Observability\ExternalServiceLogger;
use Illuminate\Http\Client\ConnectionException;

final readonly class BlueskyApiClient implements BlueskyGatewayInterface
{
    public function __construct(
        private BlueskyApiConfig $config,
        private ExternalServiceLogger $externalServiceLogger,
        private BlueskySession $session,
    ) {}

    public function searchPosts(array $params): array
    {
        return $this->get('/xrpc/app.bsky.feed.searchPosts', $params);
    }

    public function searchActors(array $params): array
    {
        return $this->get('/xrpc/app.bsky.actor.searchActors', $params);
    }

    public function getProfiles(array $actors): array
    {
        $query = [];

        foreach ($actors as $actor) {
            $query['actors'][] = $actor;
        }

        return $this->get('/xrpc/app.bsky.actor.getProfiles', $query);
    }

    public function getLikes(string $uri, ?string $cid, int $limit, ?string $cursor = null): array
    {
        return $this->get('/xrpc/app.bsky.feed.getLikes', array_filter([
            'uri' => $uri,
            'cid' => $cid,
            'limit' => $limit,
            'cursor' => $cursor,
        ], fn (mixed $value): bool => $value !== null && $value !== ''));
    }

    public function getRepostedBy(string $uri, int $limit, ?string $cursor = null): array
    {
        return $this->get('/xrpc/app.bsky.feed.getRepostedBy', array_filter([
            'uri' => $uri,
            'limit' => $limit,
            'cursor' => $cursor,
        ], fn (mixed $value): bool => $value !== null && $value !== ''));
    }

    public function getPostThread(string $uri, int $depth = 6, int $parentHeight = 6): array
    {
        return $this->get('/xrpc/app.bsky.feed.getPostThread', [
            'uri' => $uri,
            'depth' => $depth,
            'parentHeight' => $parentHeight,
        ]);
    }

    public function getAuthorFeed(string $actor, int $limit, ?string $cursor = null, ?string $filter = null): array
    {
        return $this->get('/xrpc/app.bsky.feed.getAuthorFeed', array_filter([
            'actor' => $actor,
            'limit' => $limit,
            'cursor' => $cursor,
            'filter' => $filter,
        ], fn (mixed $value): bool => $value !== null && $value !== ''));
    }

    public function getFollowers(string $actor, int $limit, ?string $cursor = null): array
    {
        return $this->get('/xrpc/app.bsky.graph.getFollowers', array_filter([
            'actor' => $actor,
            'limit' => $limit,
            'cursor' => $cursor,
        ], fn (mixed $value): bool => $value !== null && $value !== ''));
    }

    public function getFollows(string $actor, int $limit, ?string $cursor = null): array
    {
        return $this->get('/xrpc/app.bsky.graph.getFollows', array_filter([
            'actor' => $actor,
            'limit' => $limit,
            'cursor' => $cursor,
        ], fn (mixed $value): bool => $value !== null && $value !== ''));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $endpoint, array $query): array
    {
        try {
            $response = $this->session->authorizedRequest()->get($endpoint, $query);
        } catch (ConnectionException $exception) {
            $this->externalServiceLogger->logConnectionFailure('bluesky', $endpoint, $exception, [
                'query' => $query,
                'baseUrl' => $this->config->pdsUrl(),
            ]);
            throw new ExternalServiceUnavailableException(
                'errors.api.bluesky.unavailable',
                'bluesky_unavailable',
                previous: $exception,
            );
        }

        if ($response->failed()) {
            $status = $response->status();
            $this->externalServiceLogger->logHttpFailure('bluesky', $endpoint, $status, [
                'query' => $query,
                'baseUrl' => $this->config->pdsUrl(),
            ], $response->body());

            throw new ExternalServiceRequestException(
                $status === 429 ? 'errors.api.bluesky.rate_limited' : 'errors.api.bluesky.request_failed',
                $status,
                $status === 429 ? 'bluesky_rate_limited' : 'bluesky_request_failed',
            );
        }

        return $response->json() ?? [];
    }
}
