<?php

namespace App\Modules\Bluesky\Analytics\Reports\Contracts;

use Carbon\CarbonImmutable;

interface ScheduledBlueskyGatewayInterface
{
    public function getProfiles(array $actors, CarbonImmutable $deadline): array;

    public function getAuthorFeed(string $actor, int $limit, ?string $cursor, CarbonImmutable $deadline): array;
}
