import {
    initPreferences,
    preferences,
    updatePreferences,
} from '@vben/preferences';
import '@vben/styles';
import '@vben/styles/antd';

import { theme } from 'virtual:panel-extension';

import { startBrand } from './branding';
import { defaultLocale, normalize } from './languages';
import { base, logo, panel } from './panel';
async function start() {
    await initPreferences({
        namespace: 'vben-' + panel.id + '-' + base,
        overrides: {
            app: {
                name: panel.name,
                defaultHomePath: base + '/workspace',
                defaultAvatar: logo.value,
                locale: defaultLocale,
            },
            logo: { source: logo.value },
            copyright: { enable: false },
            tabbar: { persist: false, keepAlive: false },
            theme: {
                mode: theme.mode ?? 'light',
                colorPrimary: theme.colorPrimary || panel.color || '#3457d5',
            },
            shortcutKeys: { globalLockScreen: false },
            widget: {
                lockScreen: false,
                languageToggle: true,
                notification: false,
                timezone: false,
            },
            transition: { enable: false },
        },
    });
    updatePreferences({
        app: {
            locale: normalize(preferences.app.locale),
            authPageLayout: 'panel-right',
            enablePreferences: false,
        },
        widget: { languageToggle: true, refresh: true },
    });
    await startBrand();
    const { bootstrap } = await import('./bootstrap');
    await bootstrap();
}
void start();
