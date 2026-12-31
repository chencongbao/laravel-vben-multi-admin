import { createApp } from "vue";
import { createPinia } from "pinia";
import { preferences } from "@vben/preferences";
import captchaZh from "./locales/zh-CN/captcha.json";
import captchaEn from "./locales/en-US/captcha.json";
import businessZh from "./locales/zh-CN/business.json";
import businessEn from "./locales/en-US/business.json";
import permissionsZh from "./locales/zh-CN/permissions.json";
import permissionsEn from "./locales/en-US/permissions.json";
import zh from "./locales/zh-CN/menu.json";
import en from "./locales/en-US/menu.json";
import overrides from "virtual:panel-locales";
import { setupI18n, i18n } from "@vben/locales";
import { setupVbenForm, useVbenForm } from "@vben/common-ui";
import { setupVbenVxeTable } from "@vben/plugins/vxe-table";
import App from "./App.vue";
import { watch } from "vue";
import { me, restoreSession } from "./session";
import { router } from "./router";
export async function bootstrap() {
    const app = createApp(App);
    await setupI18n(app, {
        defaultLocale: preferences.app.locale,
        loadMessages: async (lang) => {
            const localized = (
                group: "menu" | "business" | "permissions",
                zhMessages: Record<string, string>,
                enMessages: Record<string, string>,
            ) => ({
                ...zhMessages,
                ...overrides["zh-CN"]?.[group],
                ...(lang === "en-US" ? enMessages : {}),
                ...overrides[lang]?.[group],
            });
            i18n.global.mergeLocaleMessage(lang, {
                menu: localized("menu", zh, en),
                business: localized("business", businessZh, businessEn),
                permission: localized("permissions", permissionsZh, permissionsEn),
                captcha: lang === "en-US" ? captchaEn : captchaZh,
            });
            return {};
        },
    });
    app.use(createPinia());
    setupVbenForm({});
    setupVbenVxeTable({ useVbenForm, configVxeTable: () => {} });
    watch(
        [() => i18n.global.locale.value, () => me.value?.labels],
        ([locale, labels]) => {
            const messages = labels?.[locale];
            if (!messages) return;
            // Laravel serializes empty associative arrays as [].
            i18n.global.mergeLocaleMessage(locale, {
                menu: { ...messages.menu },
                permission: { ...messages.permission },
            });
        },
        { flush: "sync" },
    );
    await restoreSession();
    app.use(router);
    await router.isReady();
    app.mount("#app");
}
