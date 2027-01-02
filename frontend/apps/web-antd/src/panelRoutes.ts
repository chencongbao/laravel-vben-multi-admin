import type { Component } from 'vue';

export interface PanelPage {
    load: () => Promise<{ default: Component }>;
    path: string;
    permission: string;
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
    if (!page || (!enabled && page.path === 'workspace')) return;
    return enabled && grants.includes(id + '.' + page.permission)
        ? page
        : false;
}
