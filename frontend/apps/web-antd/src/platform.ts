import { inject, provide } from 'vue';

import { api } from './session';

export const functions = ['menus', 'roles', 'permissions', 'settings'] as const;
export interface PlatformTarget {
    id: string;
    functions: (typeof functions)[number][];
    captcha: boolean;
    subjects: { label: string; value: string }[];
}
const key = Symbol('platform');
export function providePlatform(target?: PlatformTarget, scope?: string) {
    const scoped: typeof api = target
        ? (endpoint, body, signal) =>
              api(
                  endpoint,
                  body,
                  signal,
                  endpoint.startsWith('manage/')
                      ? { id: target.id, scope }
                      : undefined,
              )
        : api;
    provide(key, { api: scoped, target });
    return scoped;
}
export function usePlatform() {
    return inject<{ api: typeof api; target?: PlatformTarget }>(key, { api });
}
