import { existsSync } from "node:fs";
import { resolve } from "node:path";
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
    vite: {
        publicDir: false,
        plugins: [
            {
                name: "panel-workspace",
                transformIndexHtml(html: string) {
                    if (!process.env.VMA_DEV_META || process.env.NODE_ENV === "production")
                        return html;
                    const meta = JSON.parse(process.env.VMA_DEV_META);
                    return {
                        html,
                        tags: [
                            {
                                tag: "meta",
                                attrs: { name: "panel", content: JSON.stringify(meta) },
                                injectTo: "head" as const,
                            },
                        ],
                    };
                },
                resolveId(id: string) {
                    if (id === "virtual:panel-workspace") return "\0panel-workspace";
                },
                load(id: string) {
                    if (id !== "\0panel-workspace") return;
                    const panel = process.env.VMA_PANEL ?? "admin";
                    if (!/^[a-z][a-z0-9-]{0,47}$/.test(panel)) throw new Error("Invalid panel");
                    const path = resolve(process.cwd(), "src/panels", panel, "Workspace.vue");
                    return existsSync(path)
                        ? "export { default } from " + JSON.stringify(path)
                        : "export default undefined";
                },
            },
        ],
        server: {
            host: "127.0.0.1",
            cors: false,
            strictPort: true,
            proxy: {
                [process.env.VMA_DEV_API ?? "/api"]: {
                    target: process.env.VMA_DEV_TARGET ?? "http://127.0.0.1:8513",
                    changeOrigin: true,
                },
                "/favicon.ico": {
                    target: process.env.VMA_DEV_TARGET ?? "http://127.0.0.1:8513",
                    changeOrigin: true,
                },
            },
        },
    },
}));
