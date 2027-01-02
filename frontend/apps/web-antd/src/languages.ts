import { computed } from 'vue';

import { SUPPORT_LANGUAGES } from '@vben/constants';
import { preferences } from '@vben/preferences';

import catalog, { components } from 'virtual:languages';

import { panel } from './metadata';

export const languages = Object.entries(catalog.languages).filter(
    ([code]) => !panel.locales || panel.locales.includes(code),
);
export const fallback = catalog.fallback;
export const defaultLocale =
    panel.default_locale ?? languages[0]?.[0] ?? fallback;
export const normalize = (value: string) =>
    languages.some(([code]) => code === value) ? value : defaultLocale;
export const activeLocale = computed(() => normalize(preferences.app.locale));
export const componentLocale = computed(
    () => components[activeLocale.value] ?? components[fallback],
);
export const chain = (code: string) => [
    ...new Set([code, defaultLocale, fallback]),
];
SUPPORT_LANGUAGES.splice(
    0,
    SUPPORT_LANGUAGES.length,
    ...languages.map(([value, { label }]) => ({ label, value })),
);
