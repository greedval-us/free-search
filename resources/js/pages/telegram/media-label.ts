import type { Translate } from '@/composables/useI18n';

export const telegramMediaLabel = (
    t: Translate,
    type?: string | null,
    savedLabel?: string | null
): string => {
    if (type) {
        const key = `telegram.mediaTypes.${type}`;
        const translated = t(key);

        if (translated !== key) {
            return translated;
        }
    }

    return savedLabel || t('telegram.mediaTypes.other');
};
