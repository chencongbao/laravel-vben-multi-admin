import { createApp } from 'vue';
import { watch } from 'vue';

import { setupVbenForm, useVbenForm } from '@vben/common-ui';
import { i18n, setupI18n } from '@vben/locales';
import { setupVbenVxeTable } from '@vben/plugins/vxe-table';
import { preferences } from '@vben/preferences';

import { createPinia } from 'pinia';
import overrides from 'virtual:panel-locales';

import App from './App.vue';
import { chain, fallback } from './languages';
import { router } from './router';
import { me, restoreSession } from './session';
const resources = import.meta.glob<Record<string, string>>(
    './locales/*/*.json',
    { eager: true, import: 'default' },
);
function messages(code: string) {
    const result: Record<string, Record<string, string>> = {};
    for (const locale of chain(code).toReversed()) {
        result.pages = { ...result.pages, ...overrides[locale]?.pages };
        for (const [path, values] of Object.entries(resources)) {
            if (!path.startsWith('./locales/' + locale + '/')) continue;
            const group = path
                .split('/')
                .at(-1)!
                .replace(/\.json$/, '');
            const key = group === 'permissions' ? 'permission' : group;
            result[key] = {
                ...result[key],
                ...values,
                ...overrides[locale]?.[group],
            };
        }
    }
    return result;
}
export async function bootstrap() {
    const app = createApp(App);
    await setupI18n(app, {
        defaultLocale: preferences.app.locale,
        fallbackLocale: fallback,
        localeChain: chain,
        loadMessages: async (lang) => {
            i18n.global.mergeLocaleMessage(lang, messages(lang));
            return {};
        },
    });
    app.use(createPinia());
    setupVbenForm({});
    setupVbenVxeTable({
        localeChain: chain,
        useVbenForm,
        configVxeTable: () => {},
    });
    watch(
        [() => i18n.global.locale.value, () => me.value?.labels],
        ([locale, labels]) => {
            const current = labels?.[locale];
            const base = messages(locale);
            const menu: Record<string, string> = {
                ...base.menu,
                ...current?.menu,
            };
            for (const target of me.value?.platform ?? []) {
                const key = target.id.replaceAll('-', '_');
                for (const fn of target.functions)
                    menu['platform_' + fn + '_' + key] =
                        menu['source_audit_' + key] +
                        ' · ' +
                        menu[fn === 'settings' ? 'configuration' : fn];
            }
            // 授权或账号切换后移除上一用户的菜单和权限文案。
            i18n.global.setLocaleMessage(locale, {
                ...i18n.global.getLocaleMessage(locale),
                menu,
                permission: { ...base.permission, ...current?.permission },
            });
        },
        { flush: 'sync' },
    );
    await restoreSession();
    app.use(router);
    await router.isReady();
    app.mount('#app');
}
