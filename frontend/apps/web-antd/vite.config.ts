import { existsSync, readFileSync } from "node:fs";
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
                    if (id === "virtual:panel-locales") return "\0panel-locales";
                    if (id === "virtual:panel-workspace") return "\0panel-workspace";
                },
                load(id: string) {
                    if (id !== "\0panel-workspace" && id !== "\0panel-locales") return;
                    const panel = process.env.VMA_PANEL ?? "admin";
                    if (!/^[a-z][a-z0-9-]{0,47}$/.test(panel)) throw new Error("Invalid panel");
                    if (id === "\0panel-locales") {
                        const messages = Object.fromEntries(
                            ["zh-CN", "en-US"].map((lang) => {
                                return [
                                    lang,
                                    Object.fromEntries(
                                        ["menu", "business", "permissions"].map((group) => {
                                            const file = resolve(
                                                process.cwd(),
                                                "src/panels",
                                                panel,
                                                "locales",
                                                lang,
                                                group + ".json",
                                            );
                                            this.addWatchFile(file);
                                            return [
                                                group,
                                                existsSync(file)
                                                    ? JSON.parse(readFileSync(file, "utf8"))
                                                    : {},
                                            ];
                                        }),
                                    ),
                                ];
                            }),
                        );
                        return "export default " + JSON.stringify(messages);
                    }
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
