import { usePage } from '@inertiajs/vue3';
import type siteIntel from '@/locales/en/siteIntel.json';

export type SitePlatformType = 'auto' | keyof typeof siteIntel.seoAudit.profile;

type SeoAuditOptions = {
    defaults: { crawlLimit: number; platformType: SitePlatformType };
    crawlLimit: { min: number; max: number };
    presets: number[];
    platforms: SitePlatformType[];
};

export const useSeoAuditOptions = () => {
    const { seoAuditOptions } = usePage<{ seoAuditOptions: SeoAuditOptions }>()
        .props;

    return {
        ...seoAuditOptions,
        platforms: seoAuditOptions.platforms.map((value) => ({
            value,
            label:
                value === 'auto'
                    ? 'siteIntel.seoAudit.platformAuto'
                    : `siteIntel.seoAudit.profile.${value}`,
        })),
    };
};
