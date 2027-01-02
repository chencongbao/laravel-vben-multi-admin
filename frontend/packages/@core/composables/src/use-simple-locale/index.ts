import type { Locale } from './messages';

import { computed, ref } from 'vue';

import { createSharedComposable } from '@vueuse/core';

import { getMessages } from './messages';

export const useSimpleLocale = createSharedComposable(() => {
    const currentLocale = ref<Locale>('zh-CN');

    const fallback = ref<string[]>([]);
    const setSimpleLocale = (locale: Locale, chain: string[] = [locale]) => {
        fallback.value = chain;
        currentLocale.value = locale;
    };

    const $t = computed(() => {
        const localeMessages = getMessages(currentLocale.value, fallback.value);
        return (key: string) => {
            return localeMessages[key] || key;
        };
    });
    return {
        $t,
        currentLocale,
        setSimpleLocale,
    };
});
