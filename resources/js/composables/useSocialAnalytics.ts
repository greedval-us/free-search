import { computed, ref, shallowRef } from 'vue';
import { useAnalyticsReport } from '@/composables/useAnalyticsReport';
import type { AnalyticsReportOptions } from '@/composables/useAnalyticsReport';
import {
    getRepeatQueryParams,
    isRepeatAutorunEnabled,
    readRepeatQueryInt,
    readRepeatQueryParam,
} from '@/composables/useRepeatQuery';

type AnalyticsMode = 'account' | 'hashtag';

const DEFAULT_PAGES = 3;
const PAGES_MIN = 1;
const PAGES_MAX = 5;

export const useSocialAnalytics = <T>(
    options: AnalyticsReportOptions,
    limits: { default: number; max: number }
) => {
    const form = ref({
        mode: 'account' as AnalyticsMode,
        target: '',
        limit: limits.default,
        pages: DEFAULT_PAGES,
        dateFrom: '',
        dateTo: '',
        resolve: true,
    });

    const { load, ...report } = useAnalyticsReport<T>(options);
    const panelCollapsed = shallowRef(false);
    const canRun = computed(() => form.value.target.trim().length > 0);
    const isAccountMode = computed(() => form.value.mode === 'account');

    const clampNumber = (
        value: number,
        min: number,
        max: number,
        fallback: number
    ) => {
        if (!Number.isFinite(value)) {
            return fallback;
        }

        return Math.min(max, Math.max(min, Math.trunc(value)));
    };

    const clampLimit = () => {
        form.value.limit = clampNumber(
            form.value.limit,
            1,
            limits.max,
            limits.default
        );
    };

    const clampPages = () => {
        form.value.pages = clampNumber(
            form.value.pages,
            PAGES_MIN,
            PAGES_MAX,
            DEFAULT_PAGES
        );
    };

    const readRepeatBoolean = (value: string): boolean | null => {
        if (value === '1' || value === 'true') {
            return true;
        }

        if (value === '0' || value === 'false') {
            return false;
        }

        return null;
    };

    const runAnalytics = async () => {
        if (!canRun.value || report.loading.value) {
            return;
        }

        clampLimit();
        clampPages();
        await load({
            mode: form.value.mode,
            target: form.value.target.trim(),
            limit: form.value.limit,
            pages: form.value.pages,
            dateFrom: form.value.dateFrom || undefined,
            dateTo: form.value.dateTo || undefined,
            resolve: form.value.resolve ? 'true' : 'false',
            locale: options.locale.value,
        });
    };

    const initializeFromRepeatQuery = () => {
        const params = getRepeatQueryParams();

        if (!params) {
            return;
        }

        const tab = readRepeatQueryParam(params, ['tab']);

        if (tab !== 'analytics') {
            return;
        }

        const mode = readRepeatQueryParam(params, ['mode']);
        const target = readRepeatQueryParam(params, ['target']);
        const limit = readRepeatQueryInt(params, 'limit');
        const pages = readRepeatQueryInt(params, 'pages');
        const dateFrom = readRepeatQueryParam(params, ['dateFrom']);
        const dateTo = readRepeatQueryParam(params, ['dateTo']);
        const resolve = readRepeatQueryParam(params, ['resolve']);
        const resolveValue = readRepeatBoolean(resolve);

        if (mode === 'account' || mode === 'hashtag') {
            form.value.mode = mode;
        }

        if (target !== '') {
            form.value.target = target;
        }

        if (limit !== null) {
            form.value.limit = limit;
            clampLimit();
        }

        if (pages !== null) {
            form.value.pages = pages;
            clampPages();
        }

        if (dateFrom !== '') {
            form.value.dateFrom = dateFrom;
        }

        if (dateTo !== '') {
            form.value.dateTo = dateTo;
        }

        if (resolveValue !== null) {
            form.value.resolve = resolveValue;
        }

        if (isRepeatAutorunEnabled(params) && canRun.value) {
            void runAnalytics();
        }
    };

    return {
        ...report,
        limitMax: limits.max,
        pagesMax: PAGES_MAX,
        form,
        panelCollapsed,
        canRun,
        isAccountMode,
        clampLimit,
        clampPages,
        runAnalytics,
        initializeFromRepeatQuery,
    };
};
