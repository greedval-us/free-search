<?php

namespace App\Modules\Bluesky;

use App\Exceptions\Public\ExternalServiceRequestException;
use App\Exceptions\Public\ExternalServiceUnavailableException;
use App\Exceptions\Public\IntegrationMisconfiguredException;
use App\Modules\Bluesky\Support\BlueskyApiConfig;
use App\Modules\ParserSupport\ParserRunSourceRequestBudget;
use App\Modules\ParserSupport\ParserRunSourceRequestBudgetExceeded;
use App\Support\Observability\ExternalServiceLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

final class BlueskySession
{
    private ?string $accessJwt = null;

    public function __construct(
        private readonly BlueskyApiConfig $config,
        private readonly ExternalServiceLogger $externalServiceLogger,
        private readonly ParserRunSourceRequestBudget $sourceBudget,
    ) {}

    public function authorizedRequest(): PendingRequest
    {
        $this->accessJwt ??= $this->authenticate();

        return $this->http()->withToken($this->accessJwt);
    }

    private function authenticate(): string
    {
        $this->guardConfig();

        try {
            $response = $this->http()->post('/xrpc/com.atproto.server.createSession', [
                'identifier' => $this->config->identifier(),
                'password' => $this->config->appPassword(),
            ]);
        } catch (ConnectionException $exception) {
            $this->externalServiceLogger->logConnectionFailure(
                'bluesky',
                'createSession',
                $exception,
                ['baseUrl' => $this->config->pdsUrl()]
            );
            throw new ExternalServiceUnavailableException(
                'errors.api.bluesky.unavailable',
                'bluesky_session_unavailable',
                previous: $exception,
            );
        }

        if ($response->failed()) {
            $this->externalServiceLogger->logHttpFailure(
                'bluesky',
                'createSession',
                $response->status(),
                ['baseUrl' => $this->config->pdsUrl()]
            );
            throw new ExternalServiceRequestException(
                'errors.api.bluesky.authentication_failed',
                $response->status(),
                'bluesky_authentication_failed',
            );
        }

        $accessJwt = $response->json('accessJwt');
        if (! is_string($accessJwt) || trim($accessJwt) === '') {
            $this->externalServiceLogger->logFallback(
                'bluesky',
                'createSession',
                'missing_access_token',
                ['baseUrl' => $this->config->pdsUrl()]
            );
            throw new ExternalServiceUnavailableException(
                'errors.api.bluesky.authentication_failed',
                'bluesky_missing_access_token',
            );
        }

        return trim($accessJwt);
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->config->pdsUrl())
            ->acceptJson()
            ->asJson()
            ->timeout($this->config->timeoutSeconds())
            ->beforeSending(fn () => $this->sourceBudget->charge())
            ->retry(
                $this->config->retryAttempts(),
                $this->config->retryDelayMilliseconds(),
                when: static fn (?\Throwable $exception): bool => ! $exception instanceof ParserRunSourceRequestBudgetExceeded,
                throw: false,
            );
    }

    private function guardConfig(): void
    {
        if ($this->config->identifier() === '' || $this->config->appPassword() === '') {
            $this->externalServiceLogger->logMisconfiguration('bluesky', 'request');
            throw new IntegrationMisconfiguredException('errors.api.bluesky.not_configured', 'bluesky_not_configured');
        }

        if (! $this->isValidBaseUrl($this->config->pdsUrl())) {
            $this->externalServiceLogger->logMisconfiguration('bluesky', 'request', [
                'baseUrl' => $this->config->pdsUrl(),
            ]);
            throw new IntegrationMisconfiguredException('errors.api.bluesky.invalid_base_url', 'bluesky_invalid_base_url');
        }
    }

    private function isValidBaseUrl(string $baseUrl): bool
    {
        if ($baseUrl === '') {
            return false;
        }

        $parts = parse_url($baseUrl);

        if ($parts === false) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        return in_array($scheme, ['http', 'https'], true) && $host !== '';
    }
}
