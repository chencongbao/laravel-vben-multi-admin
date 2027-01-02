import type { Component } from 'vue';

export interface PanelPage {
    load: () => Promise<{ default: Component }>;
    path: string;
    permission?: string;
}

export function pageFor(
    pages: readonly PanelPage[],
    path: string,
    base: string,
    id: string,
    grants: readonly string[],
    enabled: boolean,
) {
    if (!path.startsWith(base + '/')) return false;
    const page = pages.find((item) => base + '/' + item.path === path);
    if (!page) return;
    if (enabled && page.path === 'workspace' && page.permission === undefined)
        return page;
    // A denied extension falls back to the built-in home, never to the protected view.
    if (
        page.path === 'workspace' &&
        (!enabled || !grants.includes(id + '.' + page.permission))
    )
        return;
    return enabled &&
        page.permission &&
        grants.includes(id + '.' + page.permission)
        ? page
        : false;
}
