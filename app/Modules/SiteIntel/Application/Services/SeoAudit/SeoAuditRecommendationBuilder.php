<?php

namespace App\Modules\SiteIntel\Application\Services\SeoAudit;

use App\Modules\SiteIntel\Enums\SiteIntelRecommendationPriority;

final class SeoAuditRecommendationBuilder
{
    private const RECOMMENDATIONS = [
        'not_indexable' => [SiteIntelRecommendationPriority::Critical, 'enable_indexing'],
        'https_missing' => [SiteIntelRecommendationPriority::Critical, 'enable_https'],
        'title_length_out_of_range' => [SiteIntelRecommendationPriority::Medium, 'improve_title_length'],
        'description_length_out_of_range' => [SiteIntelRecommendationPriority::Medium, 'improve_description_length'],
        'invalid_h1_count' => [SiteIntelRecommendationPriority::Medium, 'fix_h1_count'],
        'robots_missing' => [SiteIntelRecommendationPriority::Medium, 'add_robots_txt'],
        'sitemap_missing' => [SiteIntelRecommendationPriority::Medium, 'add_sitemap'],
        'slow_response' => [SiteIntelRecommendationPriority::Medium, 'improve_ttfb'],
        'heavy_page' => [SiteIntelRecommendationPriority::Low, 'reduce_page_size'],
        'mixed_content' => [SiteIntelRecommendationPriority::Medium, 'remove_mixed_content'],
        'missing_mobile_viewport' => [SiteIntelRecommendationPriority::Medium, 'add_viewport_meta'],
        'soft_404_detected' => [SiteIntelRecommendationPriority::Critical, 'fix_soft_404'],
        'render_blocking_resources' => [SiteIntelRecommendationPriority::Medium, 'reduce_render_blocking'],
        'pagination_signals_incomplete' => [SiteIntelRecommendationPriority::Low, 'fix_pagination_rel_links'],
        'empty_anchor_links' => [SiteIntelRecommendationPriority::Medium, 'fix_empty_anchor_text'],
        'images_missing_alt' => [SiteIntelRecommendationPriority::Medium, 'add_image_alt_attributes'],
        'thin_content_detected' => [SiteIntelRecommendationPriority::Medium, 'expand_thin_content'],
        'low_text_to_html_ratio' => [SiteIntelRecommendationPriority::Low, 'improve_text_html_ratio'],
        'low_internal_linking' => [SiteIntelRecommendationPriority::Medium, 'improve_internal_linking'],
        'html_structure_issues' => [SiteIntelRecommendationPriority::Low, 'fix_html_structure'],
        'hreflang_missing_reciprocal' => [SiteIntelRecommendationPriority::Medium, 'fix_hreflang_reciprocal_links'],
        'hreflang_missing_x_default' => [SiteIntelRecommendationPriority::Low, 'add_hreflang_x_default'],
        'crawl_budget_no_bot_hits' => [SiteIntelRecommendationPriority::Low, 'verify_bot_access_in_logs'],
        'crawl_budget_bot_5xx' => [SiteIntelRecommendationPriority::Medium, 'reduce_bot_5xx_errors'],
        'duplicate_titles' => [SiteIntelRecommendationPriority::Medium, 'deduplicate_titles'],
        'missing_canonical' => [SiteIntelRecommendationPriority::Medium, 'set_canonical_on_all_pages'],
        'hreflang_missing_self_reference' => [SiteIntelRecommendationPriority::Low, 'fix_hreflang_self_reference'],
        'sitemap_non_200_urls' => [SiteIntelRecommendationPriority::Medium, 'fix_sitemap_non_200_urls'],
    ];

    /**
     * @param  list<string>  $signals
     * @return list<array{priority: string, key: string}>
     */
    public function build(array $signals): array
    {
        $found = array_fill_keys($signals, true);
        $items = [];

        foreach (self::RECOMMENDATIONS as $signal => [$priority, $key]) {
            if (isset($found[$signal])) {
                $items[] = ['priority' => $priority->value, 'key' => $key];
            }
        }

        return $items ?: [['priority' => SiteIntelRecommendationPriority::Low->value, 'key' => 'maintain_current_setup']];
    }
}
