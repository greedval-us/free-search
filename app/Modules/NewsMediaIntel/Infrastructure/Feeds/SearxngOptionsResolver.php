<?php

namespace App\Modules\NewsMediaIntel\Infrastructure\Feeds;

use App\Modules\NewsMediaIntel\Application\Support\NewsMediaIntelConfig;
use App\Modules\NewsMediaIntel\Application\Support\NewsSearchInputPolicy;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsSearchOptionsDTO;
use Illuminate\Validation\ValidationException;

final readonly class SearxngOptionsResolver
{
    public function __construct(private NewsMediaIntelConfig $config) {}

    public function resolve(?NewsSearchOptionsDTO $options): NewsSearchOptionsDTO
    {
        $options ??= new NewsSearchOptionsDTO;
        $categories = $this->selectedValues($options->categories, [...NewsSearchInputPolicy::CATEGORIES, 'all'], 'categories');
        if (in_array('all', $categories, true)) {
            $categories = NewsSearchInputPolicy::CATEGORIES;
        }
        $categories = $categories !== [] ? $categories : ['news'];
        $language = $options->language !== '' ? $options->language : $this->config->searxngLanguage();
        if (! preg_match('/^(?:[a-z]{2,3}(?:-[a-z]{2})?|auto|all)$/iD', $language)) {
            throw ValidationException::withMessages(['language' => __('news_media_intel.errors.invalid_options')]);
        }
        $timeRange = $options->timeRange ?? $this->config->searxngTimeRange();
        if (! in_array($timeRange, NewsSearchInputPolicy::TIME_RANGES, true)) {
            throw ValidationException::withMessages(['timeRange' => __('news_media_intel.errors.invalid_options')]);
        }
        $safeSearch = $options->safeSearch === -1 ? $this->config->searxngSafeSearch() : $options->safeSearch;
        if (! in_array($safeSearch, NewsSearchInputPolicy::SAFE_SEARCH_LEVELS, true)) {
            throw ValidationException::withMessages(['safeSearch' => __('news_media_intel.errors.invalid_options')]);
        }
        $available = (array) config('osint.news_media_intel.searxng.available_engines', []);
        $allowedEngines = [];
        foreach ($categories as $category) {
            $allowedEngines = [...$allowedEngines, ...(is_array($available[$category] ?? null) ? $available[$category] : [])];
        }
        $engines = $options->engines !== [] ? $options->engines : array_values(array_intersect($this->config->searxngEngines(), $allowedEngines));
        $engines = $this->selectedValues($engines, $allowedEngines, 'engines');

        return new NewsSearchOptionsDTO(categories: $categories, language: $language, timeRange: $timeRange,
            safeSearch: $safeSearch, engines: $engines,
            maxPages: $options->maxPages > 0 ? min(NewsSearchInputPolicy::MAX_PAGES, $options->maxPages) : $this->config->searxngMaxPages());
    }

    /** @param array<mixed> $values @param array<mixed> $allowed @return list<string> */
    private function selectedValues(array $values, array $allowed, string $field): array
    {
        $selected = [];
        foreach ($values as $value) {
            if (! is_string($value) || ! in_array(mb_strtolower(trim($value)), $allowed, true)) {
                throw ValidationException::withMessages([$field => __('news_media_intel.errors.invalid_options')]);
            }
            $selected[] = mb_strtolower(trim($value));
        }

        return array_values(array_unique($selected));
    }
}
