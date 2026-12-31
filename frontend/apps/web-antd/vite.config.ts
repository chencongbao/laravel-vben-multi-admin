import { defineConfig } from "@vben/vite-config";
export default defineConfig(async () => ({
    application: {
        archiver: false,
        nitroMock: false,
        pwa: false,
        injectAppLoading: false,
        devtools: false,
        extraAppConfig: false,
    },
    vite: { server: { host: "127.0.0.1", proxy: { "/api": { target: "http://127.0.0.1:8513" } } } },
}));
