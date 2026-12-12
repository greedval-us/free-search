import { expect, it, vi } from 'vitest';
import { createSSRApp, ref } from 'vue';
import { renderToString } from 'vue/server-renderer';
import BlueskyAnalyticsTab from '@/pages/bluesky/tabs/BlueskyAnalyticsTab.vue';
import MastodonAnalyticsTab from '@/pages/mastodon/tabs/MastodonAnalyticsTab.vue';
import { useSocialBreakdown } from './useSocialBreakdown';

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({
        props: { locale: 'ru', searchLimits: { default: 3, max: 12 } },
    }),
}));

it.each([
    { source: 'bluesky', tab: BlueskyAnalyticsTab, label: 'Разрешать профиль' },
    {
        source: 'mastodon',
        tab: MastodonAnalyticsTab,
        label: 'Искать на других инстансах',
    },
] as const)(
    'renders localized controls and stats for $source',
    async ({ source, tab, label }) => {
        const html = await renderToString(createSSRApp(tab));
        expect(html).toContain(label);
        expect(html).toContain('max="12"');
        expect(html).not.toContain(`${source}.analytics.`);
        const result = ref({
            meta: {
                resolvedTarget: 'test',
                sampledPosts: 6,
                pagesRequested: 2,
                pagesLoaded: 2,
            },
            topDomains: [{ domain: 'example.com', count: 2 }],
            topTags: [{ tag: 'tag', count: 3 }],
            topLanguages: [{ language: 'ru', count: 4 }],
        });
        const breakdown = useSocialBreakdown(source, result);
        expect(breakdown.sampleItems.value.map((item) => item.value)).toEqual([
            'test',
            '6',
            '2',
            '2',
        ]);
        expect(breakdown.topDomains.value[0].label).toBe('example.com | 2');
        expect(breakdown.topTags.value[0].label).toBe('#tag | 3');
        expect(breakdown.topLanguages.value[0].value).toBe(4);
    }
);
