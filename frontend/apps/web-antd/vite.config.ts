import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import process from 'node:process';

import { defineConfig } from '@vben/vite-config';
import { readExtension } from './panel-extension.mjs';
const panelId = process.env.VMA_PANEL ?? 'admin';
const root = process.env.VMA_PANEL_ROOT ?? resolve(process.cwd(), 'src/panels');
const localeFile = resolve(process.cwd(), '../../../resources/locales.json');
const catalog = JSON.parse(readFileSync(localeFile, 'utf8'));
const languages = Object.keys(catalog.languages);
const extension = readExtension(
    root,
    panelId,
    languages,
    resolve(process.cwd(), 'src/panels'),
);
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
        resolve: {
            dedupe: ['vue', 'vue-router', 'pinia', 'ant-design-vue'],
            alias: {
                '@panel/ui': resolve(process.cwd(), 'src/panel-ui.ts'),
                '@panel/layout': resolve(process.cwd(), 'src/Layout.vue'),
                '@panel/workspace': resolve(process.cwd(), 'src/Workspace.vue'),
            },
        },

        plugins: [
            {
                name: 'panel-boundary',
                enforce: 'pre',
                load(id: string) {
                    extension.guard(id);
                },
            },

            {
                name: 'panel-workspace',
                transformIndexHtml(html: string) {
                    if (
                        !process.env.VMA_DEV_META ||
                        process.env.NODE_ENV === 'production'
                    )
                        return html;
                    const meta = JSON.parse(process.env.VMA_DEV_META);
                    return {
                        html,
                        tags: [
                            {
                                tag: 'meta',
                                attrs: {
                                    name: 'panel',
                                    content: JSON.stringify(meta),
                                },
                                injectTo: 'head' as const,
                            },
                        ],
                    };
                },
                resolveId(id: string) {
                    if (id === 'virtual:panel-extension')
                        return '\0panel-extension';
                    if (id === 'virtual:languages') return 'virtual:languages';
                    if (id === 'virtual:panel-locales')
                        return '\0panel-locales';
                    if (id === 'virtual:panel-workspace')
                        return '\0panel-workspace';
                },
                load(id: string) {
                    if (id === 'virtual:languages') {
                        this.addWatchFile(localeFile);
                        const imports = languages.map((code, index) => {
                            const ant = catalog.languages[code].ant;
                            if (!/^[a-zA-Z0-9_]+$/.test(ant))
                                throw new Error('Invalid Ant locale');
                            return (
                                'import locale' +
                                index +
                                ' from "ant-design-vue/es/locale/' +
                                ant +
                                '";'
                            );
                        });
                        const entries = languages.map(
                            (code, index) =>
                                JSON.stringify(code) + ':locale' + index,
                        );
                        return (
                            imports.join('\n') +
                            'export const components={' +
                            entries.join(',') +
                            '};export default ' +
                            JSON.stringify(catalog)
                        );
                    }
                    if (
                        ![
                            '\0panel-workspace',
                            '\0panel-locales',
                            '\0panel-extension',
                        ].includes(id)
                    )
                        return;
                    for (const path of extension.paths) this.addWatchFile(path);
                    if (id === '\0panel-extension') return extension.code;
                    if (id === '\0panel-locales')
                        return (
                            'export default ' +
                            JSON.stringify(extension.locales)
                        );
                    return extension.workspace
                        ? 'export { default } from ' +
                              JSON.stringify(extension.workspace)
                        : 'export default undefined';
                },
            },
        ],
        server: {
            fs: {
                allow: [
                    resolve(process.cwd(), '../..'),
                    resolve(root, panelId),
                ],
            },
            host: '127.0.0.1',
            cors: false,
            strictPort: true,
            proxy: {
                [process.env.VMA_DEV_API ?? '/api']: {
                    target:
                        process.env.VMA_DEV_TARGET ?? 'http://127.0.0.1:8513',
                    changeOrigin: true,
                },
                '/favicon.ico': {
                    target:
                        process.env.VMA_DEV_TARGET ?? 'http://127.0.0.1:8513',
                    changeOrigin: true,
                },
            },
        },
    },
}));
