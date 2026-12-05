/**
 * Format tampilan standar dashboard (Bahasa Indonesia).
 * Zona waktu mengikuti zona waktu UDD yang dikirim server; default Asia/Makassar.
 */
export let DEFAULT_TIMEZONE = 'Asia/Makassar';
const LOCALE = 'id-ID';

/** Pola tanggal mengikuti Pengaturan Sistem (token PHP: j, d, M, F, m, Y). */
let datePattern = 'j M Y';

/** Dipanggil sekali saat aplikasi dimuat dengan pengaturan dari server. */
export function configureFormatting(settings: { timezone?: string; date_format?: string } | undefined): void {
    if (settings?.timezone) {
        DEFAULT_TIMEZONE = settings.timezone;
    }

    if (settings?.date_format) {
        datePattern = settings.date_format;
    }
}

function formatWithPattern(date: Date, pattern: string, timeZone: string): string {
    const part = (options: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat(LOCALE, { ...options, timeZone }).format(date);
    const tokens: Record<string, () => string> = {
        j: () => part({ day: 'numeric' }),
        d: () => part({ day: '2-digit' }),
        M: () => part({ month: 'short' }).replace('.', ''),
        F: () => part({ month: 'long' }),
        m: () => part({ month: '2-digit' }),
        Y: () => part({ year: 'numeric' }),
    };

    return pattern.replace(/[jdMFmY]/g, (token) => tokens[token]());
}

const timezoneAbbreviations: Record<string, string> = {
    'Asia/Jakarta': 'WIB',
    'Asia/Pontianak': 'WIB',
    'Asia/Makassar': 'WITA',
    'Asia/Jayapura': 'WIT',
};

function toDate(value: string | number | Date | null | undefined): Date | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const date = value instanceof Date ? value : new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

export function timezoneAbbreviation(timeZone: string = DEFAULT_TIMEZONE): string {
    return timezoneAbbreviations[timeZone] ?? timeZone;
}

/** Contoh: 27 Nov 2026 */
export function formatDate(value: string | number | Date | null | undefined, timeZone: string = DEFAULT_TIMEZONE): string {
    const date = toDate(value);

    return date ? formatWithPattern(date, datePattern, timeZone) : '-';
}

/** Contoh: 27 Nov 2026, 17.00 WITA */
export function formatDateTime(value: string | number | Date | null | undefined, timeZone: string = DEFAULT_TIMEZONE): string {
    const date = toDate(value);

    return date ? `${formatWithPattern(date, datePattern, timeZone)}, ${formatTime(date, timeZone)} ${timezoneAbbreviation(timeZone)}` : '-';
}

/** Contoh: 1.250 atau 12,5 */
export function formatNumber(value: number | null | undefined, maximumFractionDigits = 0): string {
    return value === null || value === undefined ? '-' : new Intl.NumberFormat(LOCALE, { maximumFractionDigits }).format(value);
}

/** Contoh: Rp 1.250.000 */
export function formatCurrency(value: number | null | undefined): string {
    return value === null || value === undefined
        ? '-'
        : new Intl.NumberFormat(LOCALE, { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

/** Contoh: 08.05 */
export function formatTime(value: string | number | Date | null | undefined, timeZone: string = DEFAULT_TIMEZONE): string {
    const date = toDate(value);

    return date ? new Intl.DateTimeFormat(LOCALE, { hour: '2-digit', minute: '2-digit', hour12: false, timeZone }).format(date) : '—';
}
