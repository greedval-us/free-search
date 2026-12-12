<?php

namespace App\Modules\NewsMediaIntel\Infrastructure\Feeds;

use App\Modules\NewsMediaIntel\Domain\DTO\NewsMentionDTO;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsSearchOptionsDTO;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsSearchResultDTO;

/** Accumulates coverage and auxiliary results for a single search. */
final class SearxngSearchSummary
{
    private int $pagesRequested = 0;

    private int $pagesLoaded = 0;

    private int $position = 0;

    private ?int $estimatedTotal = null;

    private array $engines = [];

    private array $unresponsiveEngines = [];

    private array $suggestions = [];

    private array $corrections = [];

    private array $answers = [];

    private array $infoboxes = [];

    public function __construct(
        private readonly NewsSearchOptionsDTO $options,
        private readonly SearxngResultMapper $mapper,
    ) {}

    public function recordRequest(): void
    {
        $this->pagesRequested++;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<NewsMentionDTO>
     */
    public function addPage(array $payload): array
    {
        $this->pagesLoaded++;
        $this->mergeMetadata($payload);

        $mentions = [];
        foreach ($payload['results'] as $result) {
            // The merged-list ordinal includes invalid rows and is independent of engine rank.
            $mention = $this->mapper->mention($result, ++$this->position, $this->options->categories);
            if ($mention !== null) {
                $mentions[] = $mention;
                $this->engines = array_unique([...$this->engines, ...$mention->engines]);
            }
        }

        return $mentions;
    }

    public function hasUnresponsiveEngines(): bool
    {
        return $this->unresponsiveEngines !== [];
    }

    /** @param list<NewsMentionDTO> $mentions */
    public function result(array $mentions, string $stopReason): NewsSearchResultDTO
    {
        sort($this->engines);
        $coverage = [
            'pagesRequested' => $this->pagesRequested,
            'pagesLoaded' => $this->pagesLoaded,
            'truncated' => ! in_array($stopReason, ['empty_query', 'exhausted'], true) || $this->hasUnresponsiveEngines(),
            'stopReason' => $stopReason,
            'unresponsiveEngines' => $this->unresponsiveEngines,
            'engines' => $this->engines,
            'estimatedTotal' => $this->estimatedTotal,
            'categories' => $this->options->categories,
            'language' => $this->options->language,
            'timeRange' => $this->options->timeRange,
            'requestedEngines' => $this->options->engines,
            'maxPages' => $this->options->maxPages,
        ];

        return new NewsSearchResultDTO($mentions, $coverage, $this->suggestions, $this->corrections, $this->answers, $this->infoboxes);
    }

    /** @param array<string, mixed> $payload */
    private function mergeMetadata(array $payload): void
    {
        $this->unresponsiveEngines = $this->mapper->uniqueRecords([
            ...$this->unresponsiveEngines, ...$this->mapper->unresponsiveEngines($payload['unresponsive_engines'] ?? []),
        ], SearxngResultMapper::ENGINE_LIMIT);
        if (is_int($payload['number_of_results'] ?? null) && $payload['number_of_results'] >= 0) {
            $this->estimatedTotal = max($this->estimatedTotal ?? 0, $payload['number_of_results']);
        }
        $this->suggestions = $this->mapper->uniqueTexts([...$this->suggestions, ...$this->mapper->texts($payload['suggestions'] ?? [])]);
        $this->corrections = $this->mapper->uniqueTexts([...$this->corrections, ...$this->mapper->texts($payload['corrections'] ?? [])]);
        $this->answers = $this->mapper->uniqueTexts([
            ...$this->answers, ...$this->mapper->answers($payload['answers'] ?? []),
        ], SearxngResultMapper::ANSWER_LIMIT);
        $this->infoboxes = $this->mapper->uniqueRecords([
            ...$this->infoboxes, ...$this->mapper->infoboxes($payload['infoboxes'] ?? []),
        ], SearxngResultMapper::INFOBOX_LIMIT);
    }
}
