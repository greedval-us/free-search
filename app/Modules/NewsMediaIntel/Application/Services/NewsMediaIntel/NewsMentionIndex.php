<?php

namespace App\Modules\NewsMediaIntel\Application\Services\NewsMediaIntel;

use App\Modules\NewsMediaIntel\Domain\DTO\NewsMentionDTO;

/** Tracks all URL and content aliases within one search, including earlier pages. */
final class NewsMentionIndex
{
    /** @var array<string, int> */
    private array $linkMap = [];

    /** @var array<string, int> */
    private array $contentMap = [];

    /** @var array<int, NewsMentionDTO> */
    private array $groups = [];

    private int $nextIndex = 0;

    public function __construct(
        private readonly NewsMentionFingerprintFactory $fingerprints,
        private readonly bool $byContent,
    ) {}

    /** @param list<NewsMentionDTO> $mentions */
    public function add(array $mentions): void
    {
        foreach ($mentions as $mention) {
            $linkKey = $this->fingerprints->linkKey($mention->link);
            $contentKey = $this->byContent ? $this->fingerprints->contentKey($mention->title, $mention->snippet) : '';
            if ($linkKey === '' && $contentKey === '') {
                continue;
            }

            $matchingIndexes = [];
            if ($linkKey !== '' && isset($this->linkMap[$linkKey])) {
                $matchingIndexes[] = $this->linkMap[$linkKey];
            }
            if ($contentKey !== '' && isset($this->contentMap[$contentKey])) {
                $matchingIndexes[] = $this->contentMap[$contentKey];
            }
            $matchingIndexes = array_values(array_unique($matchingIndexes));
            sort($matchingIndexes);

            $index = $matchingIndexes[0] ?? $this->nextIndex++;
            $winner = $this->groups[$index] ?? $mention;
            $contributors = [$mention];
            foreach ($matchingIndexes as $matchingIndex) {
                $contributors[] = $this->groups[$matchingIndex];
            }
            foreach (array_slice($matchingIndexes, 1) as $matchingIndex) {
                if ($this->shouldReplace($winner, $this->groups[$matchingIndex])) {
                    $winner = $this->groups[$matchingIndex];
                }
            }
            if ($matchingIndexes !== [] && $this->shouldReplace($winner, $mention)) {
                $winner = $mention;
            }

            // A URL/content bridge joins groups; all earlier aliases must follow the same winner.
            if (count($matchingIndexes) > 1) {
                $joinedIndexes = array_fill_keys($matchingIndexes, true);
                foreach ($this->linkMap as $key => $mappedIndex) {
                    if (isset($joinedIndexes[$mappedIndex])) {
                        $this->linkMap[$key] = $index;
                    }
                }
                foreach ($this->contentMap as $key => $mappedIndex) {
                    if (isset($joinedIndexes[$mappedIndex])) {
                        $this->contentMap[$key] = $index;
                    }
                }
                foreach (array_slice($matchingIndexes, 1) as $joinedIndex) {
                    unset($this->groups[$joinedIndex]);
                }
            }

            $this->groups[$index] = $this->mergeProvenance($winner, $contributors);
            if ($linkKey !== '') {
                $this->linkMap[$linkKey] = $index;
            }
            if ($contentKey !== '') {
                $this->contentMap[$contentKey] = $index;
            }
        }
    }

    /** @return list<NewsMentionDTO> */
    public function mentions(): array
    {
        return array_values($this->groups);
    }

    /** @param list<NewsMentionDTO> $contributors */
    private function mergeProvenance(NewsMentionDTO $winner, array $contributors): NewsMentionDTO
    {
        $engines = [];
        $categories = [];
        $position = null;
        $publisher = $winner->publisher;

        foreach ($contributors as $mention) {
            $engines = [...$engines, ...$mention->engines];
            $categories = [...$categories, ...($mention->categories !== [] ? $mention->categories : [$mention->category])];
            if ($mention->position !== null && ($position === null || $mention->position < $position)) {
                $position = $mention->position;
            }
            if ($publisher === '' && $mention->publisher !== '') {
                $publisher = $mention->publisher;
            }
        }

        $engines = array_values(array_unique($engines));
        $categories = array_values(array_unique(array_filter($categories, static fn (string $category): bool => $category !== '' && $category !== 'mixed')));
        sort($engines);
        sort($categories);

        return new NewsMentionDTO(
            source: $winner->source,
            title: $winner->title,
            snippet: $winner->snippet,
            link: $winner->link,
            publishedAt: $winner->publishedAt,
            engines: $engines,
            category: count($categories) > 1 ? 'mixed' : ($categories[0] ?? $winner->category),
            position: $position,
            publisher: $publisher,
            categories: $categories,
        );
    }

    private function shouldReplace(NewsMentionDTO $existing, NewsMentionDTO $candidate): bool
    {
        $existingHasValidDate = $this->hasValidPublishedAt($existing->publishedAt);
        $candidateHasValidDate = $this->hasValidPublishedAt($candidate->publishedAt);

        if (! $existingHasValidDate && $candidateHasValidDate) {
            return true;
        }

        if ($existingHasValidDate !== $candidateHasValidDate) {
            return false;
        }

        return mb_strlen(trim($candidate->snippet)) > mb_strlen(trim($existing->snippet));
    }

    private function hasValidPublishedAt(string $value): bool
    {
        $raw = trim($value);
        if ($raw === '') {
            return false;
        }

        $timestamp = strtotime($raw);
        if ($timestamp === false) {
            return false;
        }

        return date('Y-m-d', $timestamp) !== '1970-01-01';
    }
}
