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
        $coverage = [
            'pagesRequested' => 0, 'pagesLoaded' => 0, 'truncated' => false,
            'stopReason' => $query === '' ? 'empty_query' : 'page_limit',
            'unresponsiveEngines' => [], 'engines' => [], 'estimatedTotal' => null,
            'categories' => $options->categories, 'language' => $options->language,
            'timeRange' => $options->timeRange, 'requestedEngines' => $options->engines,
            'maxPages' => $options->maxPages,
        ];
        if ($query === '') {
            return new NewsSearchResultDTO([], $coverage);
        }
        $endpoint = $this->endpoint();
        // Web visibility needs distinct URLs even when syndicated pages share their text.
        $index = $this->deduplicator->newIndex(byContent: ! in_array('general', $options->categories, true));
        $items = $seenPages = $suggestions = $corrections = $answers = $infoboxes = [];
        $position = 0;

        for ($page = 1; $page <= $options->maxPages; $page++) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                $coverage['stopReason'] = 'deadline';
                break;
            }
            $coverage['pagesRequested']++;
            try {
                $response = Http::asForm()->acceptJson()->withoutRedirecting()
                    ->connectTimeout(min(3, $remaining))
                    ->timeout(min($this->config->searxngTimeoutSeconds(), $remaining))
                    ->post($endpoint, $this->parameters($query, $page, $options));
            } catch (ConnectionException $exception) {
                $this->externalServiceLogger->logConnectionFailure('searxng', 'news_search', $exception, ['page' => $page]);
                if ($items === []) {
                    throw $this->unavailable();
                }
                $coverage['stopReason'] = 'connection_error';
                break;
            }
            if (! $response->successful()) {
                $this->externalServiceLogger->logHttpFailure('searxng', 'news_search', $response->status(), ['page' => $page]);
                if ($items === []) {
                    throw $this->unavailable();
                }
                $coverage['stopReason'] = 'http_error';
                break;
            }
            $payload = $response->json();
            if (! is_array($payload) || ! is_array($payload['results'] ?? null) || isset($payload['error'])) {
                $this->externalServiceLogger->logFallback('searxng', 'news_search', 'invalid_json_results', ['page' => $page]);
                if ($items === []) {
                    throw $this->unavailable();
                }
                $coverage['stopReason'] = 'invalid_response';
                break;
            }
            $coverage['pagesLoaded']++;
            $coverage['unresponsiveEngines'] = $this->mapper->uniqueRecords([
                ...$coverage['unresponsiveEngines'], ...$this->mapper->unresponsiveEngines($payload['unresponsive_engines'] ?? []),
            ], 32);
            if (is_int($payload['number_of_results'] ?? null) && $payload['number_of_results'] >= 0) {
                $coverage['estimatedTotal'] = max($coverage['estimatedTotal'] ?? 0, $payload['number_of_results']);
            }
            $suggestions = $this->mapper->uniqueTexts([...$suggestions, ...$this->mapper->texts($payload['suggestions'] ?? [])]);
            $corrections = $this->mapper->uniqueTexts([...$corrections, ...$this->mapper->texts($payload['corrections'] ?? [])]);
            $answers = array_slice($this->mapper->uniqueTexts([...$answers, ...$this->mapper->answers($payload['answers'] ?? [])]), 0, 10);
            $infoboxes = $this->mapper->uniqueRecords([...$infoboxes, ...$this->mapper->infoboxes($payload['infoboxes'] ?? [])], 5);
            if ($payload['results'] === []) {
                if ($coverage['unresponsiveEngines'] !== []) {
                    $this->externalServiceLogger->logFallback('searxng', 'news_search', 'engines_unavailable');
                    if ($items === []) {
                        throw $this->unavailable();
                    }
                    $coverage['stopReason'] = 'engines_unavailable';
                } else {
                    $coverage['stopReason'] = 'exhausted';
                }
                break;
            }
            $pageItems = [];
            foreach ($payload['results'] as $result) {
                // This is the observed merged-list ordinal, never an engine-specific rank.
                $mention = $this->mapper->mention($result, ++$position, $options->categories);
                if ($mention !== null) {
                    $pageItems[] = $mention;
                    $coverage['engines'] = array_values(array_unique([...$coverage['engines'], ...$mention->engines]));
                }
            }
            // Engines can ignore pageno. Exclude our changing ordinal from the fingerprint.
            $fingerprint = hash('sha256', serialize(array_map(static fn (NewsMentionDTO $mention): array => [
                $mention->link, $mention->title, $mention->snippet, $mention->publishedAt, $mention->engines, $mention->category,
            ], $pageItems)));
            if ($pageItems !== [] && isset($seenPages[$fingerprint])) {
                $coverage['stopReason'] = 'repeated_page';
                break;
            }
            $seenPages[$fingerprint] = true;
            $index->add($pageItems);
            $items = $index->mentions();
            if (count($items) >= $this->config->maxMentions()) {
                $coverage['stopReason'] = 'result_limit';
                break;
            }
            if ($pageItems === []) {
                $coverage['stopReason'] = 'invalid_results';
                break;
            }
        }
        sort($coverage['engines']);
        $coverage['truncated'] = $coverage['stopReason'] !== 'exhausted' || $coverage['unresponsiveEngines'] !== [];

        return new NewsSearchResultDTO(array_slice($items, 0, $this->config->maxMentions()), $coverage,
            $suggestions, $corrections, $answers, $infoboxes);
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
