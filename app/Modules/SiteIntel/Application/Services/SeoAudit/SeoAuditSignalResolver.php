<?php

namespace App\Modules\SiteIntel\Application\Services\SeoAudit;

final readonly class SeoAuditSignalResolver
{
    public function __construct(private SeoAuditTechnicalThresholds $thresholds) {}

    /** @return list<string> */
    public function resolve(SeoAuditContext $context): array
    {
        return [
            ...$this->indexingSignals($context),
            ...$this->technicalSignals($context),
            ...$this->qualitySignals($context),
            ...$this->crawlSignals($context),
        ];
    }

    /** @return list<string> */
    private function indexingSignals(SeoAuditContext $context): array
    {
        $signals = [];
        if ($this->thresholds->isTitleOutOfRange((int) ($context->meta['titleLength'] ?? 0))) {
            $signals[] = 'title_length_out_of_range';
        }

        if ($this->thresholds->isDescriptionOutOfRange((int) ($context->meta['descriptionLength'] ?? 0))) {
            $signals[] = 'description_length_out_of_range';
        }

        if (($context->headings['h1'] ?? 0) !== 1) {
            $signals[] = 'invalid_h1_count';
        }

        if (($context->indexability['indexable'] ?? false) !== true) {
            $signals[] = 'not_indexable';
        }

        if (($context->robots['available'] ?? false) !== true) {
            $signals[] = 'robots_missing';
        }

        if (($context->sitemap['available'] ?? false) !== true) {
            $signals[] = 'sitemap_missing';
        }

        return $signals;
    }

    /** @return list<string> */
    private function technicalSignals(SeoAuditContext $context): array
    {
        $signals = [];
        if ($this->thresholds->isSlowTtfb((int) ($context->performance['ttfbMsApprox'] ?? 0))) {
            $signals[] = 'slow_response';
        }

        if ($this->thresholds->isHeavyPage((int) ($context->performance['pageSizeKb'] ?? 0))) {
            $signals[] = 'heavy_page';
        }

        if (($context->security['https'] ?? false) !== true) {
            $signals[] = 'https_missing';
        }

        if (($context->security['mixedContent'] ?? false) === true) {
            $signals[] = 'mixed_content';
        }
        if (($context->mobileFriendly['isResponsive'] ?? false) !== true) {
            $signals[] = 'missing_mobile_viewport';
        }
        if (($context->soft404['detected'] ?? false) === true) {
            $signals[] = 'soft_404_detected';
        }
        if ($this->thresholds->hasHighRenderBlocking((int) ($context->performance['renderBlocking']['total'] ?? 0))) {
            $signals[] = 'render_blocking_resources';
        }
        if (($context->pagination['isPaginated'] ?? false) === true && ! (($context->pagination['hasRelPrev'] ?? false) && ($context->pagination['hasRelNext'] ?? false))) {
            $signals[] = 'pagination_signals_incomplete';
        }

        return $signals;
    }

    /** @return list<string> */
    private function qualitySignals(SeoAuditContext $context): array
    {
        $signals = [];
        if ((int) ($context->quality['anchors']['empty'] ?? 0) > 0) {
            $signals[] = 'empty_anchor_links';
        }
        if ((int) ($context->quality['accessibility']['imagesWithoutAlt'] ?? 0) > 0) {
            $signals[] = 'images_missing_alt';
        }
        if (($context->quality['content']['thinContent'] ?? false) === true) {
            $signals[] = 'thin_content_detected';
        }
        if (($context->quality['content']['lowTextRatio'] ?? false) === true) {
            $signals[] = 'low_text_to_html_ratio';
        }
        if (($context->quality['linkGraph']['orphanRisk'] ?? false) === true) {
            $signals[] = 'low_internal_linking';
        }
        if ((int) ($context->quality['htmlValidation']['issueCount'] ?? 0) > 0) {
            $signals[] = 'html_structure_issues';
        }

        return $signals;
    }

    /** @return list<string> */
    private function crawlSignals(SeoAuditContext $context): array
    {
        $signals = [];
        if (count($context->international['missingReciprocal'] ?? []) > 0) {
            $signals[] = 'hreflang_missing_reciprocal';
        }
        if (count($context->international['missingXDefault'] ?? []) > 0) {
            $signals[] = 'hreflang_missing_x_default';
        }
        if (SeoAuditCrawlBudgetAnalyzer::hasData($context->crawlBudget)) {
            if (($context->crawlBudget['botHits'] ?? null) === 0) {
                $signals[] = 'crawl_budget_no_bot_hits';
            }
            if ((int) ($context->crawlBudget['statusBuckets']['5xx'] ?? 0) > 0) {
                $signals[] = 'crawl_budget_bot_5xx';
            }
        }

        $duplicateTitles = is_array($context->crawl['duplicates']['titles'] ?? null) ? $context->crawl['duplicates']['titles'] : [];
        if ($duplicateTitles !== []) {
            $signals[] = 'duplicate_titles';
        }

        $canonicalMissing = is_array($context->crawl['canonicalAudit']['missing'] ?? null) ? $context->crawl['canonicalAudit']['missing'] : [];
        if ($canonicalMissing !== []) {
            $signals[] = 'missing_canonical';
        }

        $hreflangConflicts = is_array($context->crawl['hreflangAudit']['duplicateLangTags'] ?? null) ? $context->crawl['hreflangAudit']['duplicateLangTags'] : [];
        if ($hreflangConflicts !== []) {
            $signals[] = 'hreflang_conflicts';
        }

        if (is_array($context->crawl['hreflangAudit']['pagesWithoutSelfReference'] ?? null) && $context->crawl['hreflangAudit']['pagesWithoutSelfReference'] !== []) {
            $signals[] = 'hreflang_missing_self_reference';
        }

        $sitemapNon200 = is_array($context->sitemapAudit['non200'] ?? null) ? $context->sitemapAudit['non200'] : [];
        if ($sitemapNon200 !== []) {
            $signals[] = 'sitemap_non_200_urls';
        }

        return $signals;
    }
}
