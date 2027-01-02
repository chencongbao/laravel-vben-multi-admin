import { computed, ref } from 'vue';

import { preferences } from '@vben/preferences';

import { makeLogo, themeColor } from './brandLogo';
import { activeLocale, chain } from './languages';
import { panel } from './metadata';
export { base, panel } from './metadata';
export type BrandText = Record<'brand' | 'subtitle' | 'title', string>;
export type Brand = Record<
    | 'brand'
    | 'brand_en'
    | 'color'
    | 'favicon'
    | 'hero'
    | 'logo'
    | 'logo_color'
    | 'logo_mode'
    | 'logo_text'
    | 'subtitle'
    | 'subtitle_en'
    | 'title'
    | 'title_en'
    | 'version',
    string
> & { translations?: Record<string, BrandText>; uses_default_color?: boolean };
export const branding = ref<Brand>({
    brand: panel.brand || panel.name,
    brand_en: '',
    color: panel.color || '#3457d5',
    logo_mode: 'initials',
    logo_text: '',
    logo_color: '',
    logo: '',
    hero: '',
    favicon: '',
    title: '',
    title_en: '',
    subtitle: '',
    subtitle_en: '',
    version: '',
});

export function localizedBrand(data: Brand, field: keyof BrandText) {
    for (const code of chain(activeLocale.value)) {
        const text = data.translations?.[code]?.[field];
        if (text) return text;
    }
    return data[field];
}
export const brandName = computed(() =>
    localizedBrand(branding.value, 'brand'),
);
export const accent = computed(() =>
    themeColor(preferences.theme.colorPrimary || branding.value.color),
);
export const logo = computed(() =>
    makeLogo(branding.value, brandName.value, accent.value),
);
