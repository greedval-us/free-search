import { describe, expect, it } from 'vitest';
import { telegramMediaLabel } from './media-label';

describe('Telegram media labels', () => {
    const labels: Record<string, string> = {
        'telegram.mediaTypes.photo': 'Photo',
        'telegram.mediaTypes.other': 'Media',
    };
    const t = (key: string) => labels[key] ?? key;

    it('uses the selected language before the source label', () => {
        expect(telegramMediaLabel(t, 'photo', 'Фото')).toBe('Photo');
    });

    it('keeps labels from old reports and handles unknown types', () => {
        expect(telegramMediaLabel(t, undefined, 'Old label')).toBe('Old label');
        expect(telegramMediaLabel(t, 'future', 'Saved')).toBe('Saved');
        expect(telegramMediaLabel(t, 'future')).toBe('Media');
    });
});
