import { Tags } from 'lucide-vue-next';
import { computed } from 'vue';
import type { Ref } from 'vue';
import { useI18n } from '@/composables/useI18n';
import { useLocaleFormatters } from '@/composables/useLocaleFormatters';

export type SocialSource = 'bluesky' | 'mastodon';
type Breakdown = {
    meta: {
        resolvedTarget: string;
        sampledPosts: number;
        pagesRequested: number;
        pagesLoaded: number;
    };
    topDomains: Array<{ domain: string; count: number }>;
    topTags: Array<{ tag: string; count: number }>;
    topLanguages: Array<{ language: string; count: number }>;
};

export function useSocialBreakdown(
    source: SocialSource,
    result: Readonly<Ref<Breakdown | null>>
) {
    const { t, locale } = useI18n();
    const { formatNumber: fmt } = useLocaleFormatters(locale);

    const sampleItems = computed(() =>
        result.value
            ? [
                  {
                      label: t(`${source}.analytics.sampleTarget`),
                      value: result.value.meta.resolvedTarget,
                  },
                  {
                      label: t(`${source}.analytics.sampledPosts`),
                      value: fmt(result.value.meta.sampledPosts),
                  },
                  {
                      label: t(`${source}.analytics.pagesRequested`),
                      value: fmt(result.value.meta.pagesRequested),
                  },
                  {
                      label: t(`${source}.analytics.pagesLoaded`),
                      value: fmt(result.value.meta.pagesLoaded),
                  },
              ]
            : []
    );

    const topDomains = computed(
        () =>
            result.value?.topDomains.map((domain) => ({
                key: domain.domain,
                label: `${domain.domain} | ${domain.count}`,
            })) ?? []
    );

    const topTags = computed(
        () =>
            result.value?.topTags.map((tag) => ({
                key: tag.tag,
                label: `#${tag.tag} | ${tag.count}`,
                icon: Tags,
            })) ?? []
    );

    const topLanguages = computed(
        () =>
            result.value?.topLanguages.map((language) => ({
                key: language.language || 'unknown',
                title: language.language || '-',
                value: language.count,
            })) ?? []
    );

    return { sampleItems, topDomains, topTags, topLanguages };
}
