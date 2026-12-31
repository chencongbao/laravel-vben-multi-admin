import { initPreferences } from "@vben/preferences";
import "@vben/styles";
import "@vben/styles/antd";
import { createApp } from "vue";
import App from "./App.vue";

async function start() {
    await initPreferences({ namespace: "multi-admin", overrides: { theme: { mode: "light" } } });
    createApp(App).mount("#app");
}
void start();
