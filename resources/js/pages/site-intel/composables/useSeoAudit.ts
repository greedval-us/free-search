import { computed, reactive, ref, shallowRef } from 'vue';
import { apiRequest, resolveClientErrorMessage } from '@/lib/api';
import { getDocumentLocale } from '@/lib/locale';
import { seoAudit, seoReport } from '@/routes/site-intel';
import { useSeoAuditOptions } from '../lib/seo-audit-options';
import type { SiteIntelSeoAuditResult } from '../types';

type TranslateFn = (key: string) => string;

export const useSeoAudit = (t: TranslateFn) => {
    const { defaults, presets, platforms } = useSeoAuditOptions();
    const form = reactive({
        target: '',
        ...defaults,
    });

    const loading = ref(false);
    const error = ref<string | null>(null);
    const result = ref<SiteIntelSeoAuditResult | null>(null);
    const reportQuery = shallowRef<{
        target: string;
        crawl_limit: string;
        platform_type: string;
    } | null>(null);

    const canAnalyze = computed(() => form.target.trim().length >= 3);
    const canUseReportActions = computed(
        () => !loading.value && reportQuery.value !== null
    );

    const analyze = async () => {
        if (loading.value) {
            return;
        }

        if (!canAnalyze.value) {
            error.value = t('siteIntel.seoAudit.errors.targetRequired');

            return;
        }

        loading.value = true;
        error.value = null;
        result.value = null;
        reportQuery.value = null;
        // The snapshot key is the submitted request, even when the target redirects.
        const query = {
            target: form.target.trim(),
            crawl_limit: String(form.crawlLimit),
            platform_type: form.platformType,
        };

        try {
            const apiResult = await apiRequest<SiteIntelSeoAuditResult>(
                seoAudit.url(),
                {
                    method: 'GET',
                    query,
                }
            );

            if (!apiResult.ok) {
                error.value =
                    apiResult.message ??
                    t('siteIntel.seoAudit.errors.analyzeFailed');

                return;
            }

            result.value = apiResult.data;
            reportQuery.value = query;
        } catch (exception) {
            error.value = resolveClientErrorMessage(
                exception,
                t('siteIntel.seoAudit.errors.analyzeFailed')
            );
        } finally {
            loading.value = false;
        }
    };

    const showReport = (download: boolean) => {
        if (typeof window === 'undefined' || !reportQuery.value) {
            return;
        }

        const url = seoReport.url({
            query: {
                ...reportQuery.value,
                locale: getDocumentLocale(),
                download: download ? '1' : undefined,
            },
        });

        window.open(url, '_blank', 'noopener,noreferrer');
    };

    return {
        form,
        presets,
        platforms,
        loading,
        error,
        result,
        canAnalyze,
        canUseReportActions,
        analyze,
        openReport: () => showReport(false),
        downloadReport: () => showReport(true),
    };
};
