import { router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

import { translations } from '@/lib/i18n';
import type { Locale } from '@/lib/i18n';

const COOKIE_NAME = 'locale';
const STORAGE_KEY = 'app_locale';

const normalizeLocale = (value: unknown): Locale | null => {
    if (typeof value !== 'string') {
        return null;
    }

    const base = value.toLowerCase().trim().split(/[-_]/)[0];

    if (base === 'nb' || base === 'no' || base === 'nn') {
        return 'nb';
    }

    if (base === 'en') {
        return 'en';
    }

    return null;
};

const readCookieLocale = (): Locale | null => {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie.match(/(?:^|;\s*)locale=([^;]+)/);

    return match ? normalizeLocale(decodeURIComponent(match[1])) : null;
};

const setCookie = (value: Locale) => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = 365 * 24 * 60 * 60;
    document.cookie = `${COOKIE_NAME}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const locale = ref<Locale>('en');

export function initializeLocale(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const fromCookie = readCookieLocale();
    const fromStorage = normalizeLocale(localStorage.getItem(STORAGE_KEY));
    const fromBrowser = normalizeLocale(navigator.language);

    const resolved = fromCookie || fromStorage || fromBrowser || 'en';
    locale.value = resolved;
    document.documentElement.lang = resolved;
    setCookie(resolved);
    localStorage.setItem(STORAGE_KEY, resolved);
}

export function useLocale() {
    try {
        const page = usePage();
        const serverLocale = normalizeLocale(page?.props?.locale);

        if (serverLocale && !readCookieLocale()) {
            locale.value = serverLocale;
        }
    } catch {
        // Outside Inertia setup context (e.g. unit test)
    }

    const setLocale = (next: Locale) => {
        if (locale.value === next) {
            return;
        }

        locale.value = next;
        setCookie(next);

        if (typeof window !== 'undefined') {
            localStorage.setItem(STORAGE_KEY, next);
            document.documentElement.lang = next;
        }

        try {
            router.reload();
        } catch {
            // Safe fallback if router unavailable
        }
    };

    const t = (
        key: string,
        params?: Record<string, string | number>,
    ): string => {
        const currentDict = translations[locale.value] ?? translations.en;
        let text = currentDict[key] ?? translations.en[key] ?? key;

        if (params) {
            for (const [paramKey, paramValue] of Object.entries(params)) {
                text = text.replaceAll(`{${paramKey}}`, String(paramValue));
            }
        }

        return text;
    };

    const genderLabel = (sex?: string | null): string => {
        const s = (sex || '').toUpperCase();

        if (s === 'M') {
            return t('common.male');
        }

        if (s === 'F') {
            return t('common.female');
        }

        return t('common.unknown');
    };

    return {
        locale,
        setLocale,
        t,
        genderLabel,
    };
}
