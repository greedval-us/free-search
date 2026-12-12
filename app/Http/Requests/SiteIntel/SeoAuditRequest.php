<?php

namespace App\Http\Requests\SiteIntel;

use App\Http\Requests\LocalizedFormRequest;
use App\Modules\SiteIntel\Application\Support\SeoAuditOptions;
use App\Modules\SiteIntel\Support\DomainNormalizer;
use Illuminate\Validation\Rule;

class SeoAuditRequest extends LocalizedFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target' => ['required', 'string', 'max:512'],
            'crawl_limit' => ['nullable', 'integer', 'min:'.SeoAuditOptions::MIN_CRAWL_LIMIT, 'max:'.SeoAuditOptions::MAX_CRAWL_LIMIT],
            'platform_type' => ['nullable', 'string', Rule::in(SeoAuditOptions::PLATFORM_TYPES)],
            'locale' => $this->localeRule(),
        ];
    }

    public function target(): string
    {
        return (string) $this->validated('target');
    }

    public function normalizedUrl(): ?string
    {
        return DomainNormalizer::normalizeUrl($this->target());
    }

    public function crawlLimit(): int
    {
        return (int) ($this->validated('crawl_limit') ?? SeoAuditOptions::DEFAULT_CRAWL_LIMIT);
    }

    public function locale(): string
    {
        return $this->resolveLocale();
    }

    public function platformType(): ?string
    {
        return SeoAuditOptions::forcedProfile($this->validated('platform_type'));
    }
}
