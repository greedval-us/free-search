<?php

namespace App\Modules\NewsMediaIntel\Infrastructure\Feeds;

use App\Exceptions\Public\ExternalServiceUnavailableException;
use App\Modules\NewsMediaIntel\Application\Contracts\SearxngSearchClientInterface;
use App\Modules\NewsMediaIntel\Application\Services\NewsMediaIntel\NewsMentionDeduplicator;
use App\Modules\NewsMediaIntel\Application\Support\NewsMediaIntelConfig;
use App\Modules\NewsMediaIntel\Application\Support\NewsSearchInputPolicy;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsMentionDTO;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsSearchOptionsDTO;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsSearchResultDTO;
use App\Support\Observability\ExternalServiceLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class SearxngSearchClient implements SearxngSearchClientInterface
{
    private const CONNECT_TIMEOUT_SECONDS = 3;

    public function __construct(
        private readonly NewsMediaIntelConfig $config,
        private readonly ExternalServiceLogger $externalServiceLogger,
        private readonly NewsMentionDeduplicator $deduplicator,
        private readonly SearxngResultMapper $mapper = new SearxngResultMapper,
    ) {}

    public function search(string $query, ?NewsSearchOptionsDTO $options = null, ?float $deadline = null): NewsSearchResultDTO
    {
        if (NewsSearchInputPolicy::hasForbiddenQuerySyntax($query)) {
            throw ValidationException::withMessages(['query' => __('news_media_intel.errors.query_routing')]);
        }
        $query = trim($query);
        $options = (new SearxngOptionsResolver($this->config))->resolve($options);
        $deadline = min($deadline ?? INF, microtime(true) + $this->config->searxngRequestBudgetSeconds());
        $summary = new SearxngSearchSummary($options, $this->mapper);
        if ($query === '') {
            return $summary->result([], 'empty_query');
        }

        $endpoint = $this->endpoint();
        // Web visibility needs distinct URLs even when syndicated pages share their text.
        $index = $this->deduplicator->newIndex(byContent: ! in_array('general', $options->categories, true));
        $items = $seenPages = [];
        $stopReason = 'page_limit';

        for ($page = 1; $page <= $options->maxPages; $page++) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                $stopReason = 'deadline';
                break;
            }

            $summary->recordRequest();
            $payload = $this->fetchPage($endpoint, $this->parameters($query, $page, $options), $remaining);
            if (is_string($payload)) {
                if ($items === []) {
                    throw $this->unavailable();
                }
                $stopReason = $payload;
                break;
            }

            $pageItems = $summary->addPage($payload);
            if ($payload['results'] === []) {
                $stopReason = 'exhausted';
                if ($summary->hasUnresponsiveEngines()) {
                    $this->externalServiceLogger->logFallback('searxng', 'news_search', 'engines_unavailable');
                    if ($items === []) {
                        throw $this->unavailable();
                    }
                    $stopReason = 'engines_unavailable';
                }
                break;
            }
            if ($pageItems === []) {
                $stopReason = 'invalid_results';
                break;
            }

            $fingerprint = $this->pageFingerprint($pageItems);
            if (isset($seenPages[$fingerprint])) {
                $stopReason = 'repeated_page';
                break;
            }
            $seenPages[$fingerprint] = true;
            $index->add($pageItems);
            $items = $index->mentions();
            if (count($items) >= $this->config->maxMentions()) {
                $stopReason = 'result_limit';
                break;
            }
        }

        return $summary->result(array_slice($items, 0, $this->config->maxMentions()), $stopReason);
    }

    /**
     * @param  array<string, int|string>  $parameters
     * @return array<string, mixed>|'connection_error'|'http_error'|'invalid_response'
     */
    private function fetchPage(string $endpoint, array $parameters, float $remaining): array|string
    {
        $context = ['page' => $parameters['pageno']];
        try {
            $response = Http::asForm()->acceptJson()->withoutRedirecting()
                ->connectTimeout(min(self::CONNECT_TIMEOUT_SECONDS, $remaining))
                ->timeout(min($this->config->searxngTimeoutSeconds(), $remaining))
                ->post($endpoint, $parameters);
        } catch (ConnectionException $exception) {
            $this->externalServiceLogger->logConnectionFailure('searxng', 'news_search', $exception, $context);

            return 'connection_error';
        }

        if (! $response->successful()) {
            $this->externalServiceLogger->logHttpFailure('searxng', 'news_search', $response->status(), $context);

            return 'http_error';
        }

        $payload = $response->json();
        if (! is_array($payload) || ! is_array($payload['results'] ?? null) || isset($payload['error'])) {
            $this->externalServiceLogger->logFallback('searxng', 'news_search', 'invalid_json_results', $context);

            return 'invalid_response';
        }

        return $payload;
    }

    /** @param list<NewsMentionDTO> $mentions */
    private function pageFingerprint(array $mentions): string
    {
        // Engines can ignore pageno. Exclude our changing ordinal from the fingerprint.
        return hash('sha256', serialize(array_map(static fn (NewsMentionDTO $mention): array => [
            $mention->link, $mention->title, $mention->snippet, $mention->publishedAt, $mention->engines, $mention->category,
        ], $mentions)));
    }

    private function endpoint(): string
    {
        $url = $this->config->searxngBaseUrl();
        $parts = parse_url($url);
        if (! $this->mapper->isHttpUrl($url) || ! is_array($parts)
            || array_key_exists('query', $parts) || array_key_exists('fragment', $parts)) {
            $this->externalServiceLogger->logMisconfiguration('searxng', 'news_search');
            throw new ExternalServiceUnavailableException('errors.news_media_intel.configuration', 'news_search_configuration');
        }

        return rtrim($url, '/').'/search';
    }

    /** @return array<string, int|string> */
    private function parameters(string $query, int $page, NewsSearchOptionsDTO $options): array
    {
        $parameters = ['q' => $query, 'format' => 'json', 'language' => $options->language,
            'pageno' => $page, 'safesearch' => $options->safeSearch];
        if ($options->engines !== []) {
            // Supplying categories here would add all category engines to this selection.
            $parameters['engines'] = implode(',', $options->engines);
        } else {
            $parameters['categories'] = implode(',', $options->categories);
        }
        if ($options->timeRange !== '') {
            $parameters['time_range'] = $options->timeRange;
        }

        return $parameters;
    }

    private function unavailable(): ExternalServiceUnavailableException
    {
        return new ExternalServiceUnavailableException('errors.news_media_intel.unavailable', 'news_search_unavailable');
    }
}
