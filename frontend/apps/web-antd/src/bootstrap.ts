import { createApp } from "vue";
import { createPinia } from "pinia";
import { preferences } from "@vben/preferences";
import { setupI18n } from "@vben/locales";
import { setupVbenForm, useVbenForm } from "@vben/common-ui";
import { setupVbenVxeTable } from "@vben/plugins/vxe-table";
import App from "./App.vue";
import { router } from "./router";
export async function bootstrap() {
    const app = createApp(App);
    await setupI18n(app, { defaultLocale: preferences.app.locale });
    app.use(createPinia());
    setupVbenForm({});
    setupVbenVxeTable({ useVbenForm, configVxeTable: () => {} });
    app.use(router);
    await router.isReady();
    app.mount("#app");
}
