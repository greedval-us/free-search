<?php

namespace App\Modules\NewsMediaIntel\Application\Services\NewsMediaIntel;

use App\Modules\NewsMediaIntel\Domain\DTO\NewsMentionDTO;

final class NewsMentionDeduplicator
{
    public function __construct(
        private readonly NewsMentionFingerprintFactory $fingerprints,
    ) {}

    /**
     * @param  array<int, NewsMentionDTO>  $mentions
     * @return array<int, NewsMentionDTO>
     */
    public function deduplicate(array $mentions, bool $byContent = true): array
    {
        $index = $this->newIndex($byContent);
        $index->add($mentions);

        return $index->mentions();
    }

    public function newIndex(bool $byContent = true): NewsMentionIndex
    {
        return new NewsMentionIndex($this->fingerprints, $byContent);
    }
}
