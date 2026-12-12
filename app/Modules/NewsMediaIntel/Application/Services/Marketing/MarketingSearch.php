<?php

namespace App\Modules\NewsMediaIntel\Application\Services\Marketing;

use App\Exceptions\Public\ExternalServiceUnavailableException;
use App\Modules\NewsMediaIntel\Application\Contracts\SearxngSearchClientInterface;
use App\Modules\NewsMediaIntel\Application\Support\NewsMediaIntelConfig;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsMarketingLookupDTO;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsSearchOptionsDTO;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsSearchResultDTO;

final readonly class MarketingSearch
{
    private const CATEGORIES = ['general', 'news'];

    public function __construct(
        private SearxngSearchClientInterface $search,
        private NewsMediaIntelConfig $config,
        private MarketingMentionSet $mentionSet,
    ) {}

    /** @return array{sets: array, results: array<string, NewsSearchResultDTO>, coverage: array, options: array} */
    public function collect(NewsMarketingLookupDTO $lookup): array
    {
        $started = microtime(true);
        $budget = $this->config->searxngRequestBudgetSeconds();
        $options = $this->config->withSearchDefaults($lookup->options);
        $coverage = $results = [];
        $failure = null;

        foreach (self::CATEGORIES as $index => $category) {
            $engines = $this->engines($options->engines, $category);
            $coverage[$category] = $this->emptyCoverage($options, $category, $engines);
            if ($options->engines !== [] && $engines === []) {
                $coverage[$category] = [...$coverage[$category], 'status' => 'unavailable', 'stopReason' => 'no_selected_engines'];

                continue;
            }

            $request = new NewsSearchOptionsDTO(
                categories: [$category],
                language: $options->language,
                timeRange: $options->timeRange,
                safeSearch: $options->safeSearch,
                engines: $engines,
                maxPages: $options->maxPages,
            );
            // Reserve time for news, while letting it use any time left by the first search.
            $deadline = $started + $budget * ($index + 1) / count(self::CATEGORIES);
            try {
                $result = $this->search->search(trim($lookup->query), $request, $deadline);
                $results[$category] = $result;
                $coverage[$category] = [...$coverage[$category], ...$result->coverage, 'status' => 'ok'];
            } catch (ExternalServiceUnavailableException $exception) {
                $failure = $exception;
                $coverage[$category] = [...$coverage[$category], 'status' => 'unavailable', 'stopReason' => 'service_unavailable'];
            }
        }
        if ($results === []) {
            throw $failure ?? new ExternalServiceUnavailableException('errors.news_media_intel.unavailable', 'news_search_unavailable');
        }

        $categories = array_map(static fn (NewsSearchResultDTO $result): array => $result->mentions, $results);
        $all = $this->mentionSet->merge($categories);
        $sets = $this->mentionSet->limit($all, $this->config->maxMentions());
        $truncated = count($all) > count($sets);
        $coverage['partial'] = $truncated || count($results) < count(self::CATEGORIES)
            || array_filter($coverage, static fn (array $item): bool => $item['truncated'] === true || $item['unresponsiveEngines'] !== []) !== [];
        $coverage['analyticsSampleTruncated'] = $truncated;

        return [
            'sets' => $sets,
            'results' => $results,
            'coverage' => $coverage,
            'options' => $this->effectiveOptions($options, $results),
        ];
    }

    private function engines(array $selected, string $category): array
    {
        if ($selected === []) {
            return [];
        }

        return array_values(array_intersect($selected, (array) config('osint.news_media_intel.searxng.available_engines.'.$category, [])));
    }

    private function effectiveOptions(NewsSearchOptionsDTO $options, array $results): array
    {
        $effective = [...$options->toArray(), 'categories' => self::CATEGORIES];
        $engines = [];
        $hasEngineCoverage = false;
        foreach ($results as $result) {
            foreach (['language', 'timeRange', 'maxPages'] as $key) {
                if (array_key_exists($key, $result->coverage)) {
                    $effective[$key] = $result->coverage[$key];
                }
            }
            if (array_key_exists('requestedEngines', $result->coverage)) {
                $engines = [...$engines, ...$result->coverage['requestedEngines']];
                $hasEngineCoverage = true;
            }
        }
        if ($hasEngineCoverage) {
            $effective['engines'] = array_values(array_unique($engines));
        }

        return $effective;
    }

    private function emptyCoverage(NewsSearchOptionsDTO $options, string $category, array $engines): array
    {
        return ['pagesRequested' => 0, 'pagesLoaded' => 0, 'engines' => [], 'unresponsiveEngines' => [],
            'estimatedTotal' => null, 'truncated' => false, 'stopReason' => 'exhausted',
            'categories' => [$category], 'language' => $options->language,
            'timeRange' => $options->timeRange, 'requestedEngines' => $engines,
            'maxPages' => $options->maxPages];
    }
}
