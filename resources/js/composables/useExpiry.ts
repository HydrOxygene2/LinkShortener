export type ExpiryPreset = '1h' | '24h' | '7d' | '30d' | 'never';

/**
 * Convert an expiry preset into a value for a `datetime-local` input
 * (local time, "YYYY-MM-DDTHH:MM"). "never" clears the field.
 */
export function expiryPresetValue(preset: ExpiryPreset): string {
    if (preset === 'never') {
        return '';
    }

    const hours: Record<Exclude<ExpiryPreset, 'never'>, number> = {
        '1h': 1,
        '24h': 24,
        '7d': 24 * 7,
        '30d': 24 * 30,
    };

    const date = new Date(Date.now() + hours[preset] * 3600 * 1000);

    // Shift by the timezone offset so slice() yields local (not UTC) time.
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}

/** Preset options for rendering the quick buttons. */
export const EXPIRY_PRESETS: { key: ExpiryPreset; label: string }[] = [
    { key: '1h', label: '1 hour' },
    { key: '24h', label: '24 hours' },
    { key: '7d', label: '7 days' },
    { key: '30d', label: '30 days' },
    { key: 'never', label: 'Never' },
];
