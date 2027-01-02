declare module 'virtual:panel-workspace' {
    const workspace: import('vue').Component | undefined;
    export default workspace;
}

declare module 'virtual:panel-locales' {
    const messages: Record<string, Record<string, Record<string, string>>>;
    export default messages;
}

declare module 'virtual:languages' {
    const catalog: {
        fallback: string;
        languages: Record<
            string,
            { label: string; laravel: string; legacy?: '' | '_en' }
        >;
    };
    export const components: Record<
        string,
        typeof import('ant-design-vue/es/locale/zh_CN').default
    >;
    export default catalog;
}

declare module 'virtual:panel-extension' {
    export const panelId: string;
    export const theme: {
        colorPrimary?: string;
        mode?: 'auto' | 'dark' | 'light';
    };
    export const pages: readonly import('./panelRoutes').PanelPage[];
    export const layout: import('./panelRoutes').PanelPage['load'] | undefined;
}
