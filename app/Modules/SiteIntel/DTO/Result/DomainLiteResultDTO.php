<?php

namespace App\Modules\SiteIntel\DTO\Result;

use App\Support\Contracts\ArrayPayloadable;

final class DomainLiteResultDTO implements ArrayPayloadable
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private readonly array $payload,
    ) {}

    public function daysToExpiry(): ?int
    {
        return $this->payload['whois']['timing']['daysToExpiry'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->payload;
    }
}
