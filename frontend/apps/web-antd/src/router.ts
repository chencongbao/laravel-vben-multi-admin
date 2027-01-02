import type { MenuRecordRaw } from '@vben/types';

import { type Component, markRaw, ref, watchEffect } from 'vue';
import {
    createRouter,
    createWebHistory,
    type RouteRecordRaw,
} from 'vue-router';

import {
    BookOpenText,
    Circle,
    Grid,
    InspectionPanel,
    LayoutGrid,
    List,
    LockKeyhole,
    MailCheck,
    Menu,
    PanelLeft,
    Settings,
    SquareCheckBig,
    UserRoundPen,
} from '@vben/icons';
import { $t } from '@vben/locales';
import { useAccessStore, useTabbarStore } from '@vben/stores';

import { layout, pages } from 'virtual:panel-extension';

import { base, brandName, panel } from './panel';
import { pageFor, type PanelPage } from './panelRoutes';
import { functions } from './platform';
import {
    allowedSecurity,
    limited,
    me,
    menus,
    modulesAllowed,
    permissions,
} from './session';
const entry = base + '/login';
export const home = ref(entry);
export const router = createRouter({
    history: createWebHistory(),
    routes: [
        {
            path: entry,
            component: () => import('./Auth.vue'),
            children: [
                {
                    path: base + '/forgot-password',
                    name: 'ForgotPassword',
                    component: () => import('./Recovery.vue'),
                    meta: { title: 'business.forgot' },
                },
                {
                    path: '',
                    name: 'Login',
                    component: () => import('./Login.vue'),
                    meta: { title: 'business.signIn' },
                },
            ],
        },
        {
            path: base,
            name: 'Shell',
            component: layout ?? (() => import('./Layout.vue')),
            meta: { title: panel.name, hideInBreadcrumb: true },
            children: [],
        },
        {
            path: '/:pathMatch(.*)*',
            redirect: () => (me.value ? home.value : entry),
        },
    ],
});
router.beforeEach((to) => {
    if (to.name === 'ForgotPassword' && panel.modules?.password_reset === false)
        return entry;
    if (!me.value)
        return to.name === 'Login' || to.name === 'ForgotPassword' || entry;
    if (to.name === 'Login' || to.name === 'Shell') return home.value;
    if (!allowed.has(to.path)) return home.value;
    if (to.hash || Object.keys(to.query).length > 0) return to.path;
    return true;
});
watchEffect(() => {
    const title = router.currentRoute.value.meta.title;
    if (title) document.title = $t(String(title)) + ' · ' + brandName.value;
});
const icons: Record<string, Component> = {
    users: UserRoundPen,
    roles: Grid,
    permissions: SquareCheckBig,
    menus: Menu,
    settings: Settings,
    enrollment: LockKeyhole,
    devices: PanelLeft,
    login: MailCheck,
    operation: List,
};
const allowed = new Set<string>();
const remove: Array<() => void> = [];
function clearRoutes() {
    allowed.clear();
    for (const dispose of remove.splice(0)) dispose();
    useTabbarStore().$reset();
}
export function resetNavigation() {
    clearRoutes();
    useAccessStore().$reset();
    home.value = entry;
    void router.replace(entry);
}
export async function activate(refresh = false, target?: string) {
    const prev = router.currentRoute.value.path;
    const access = useAccessStore();
    const nav: MenuRecordRaw[] = [];
    const routes: RouteRecordRaw[] = [];
    clearRoutes();
    const workspace = () => import('./Workspace.vue');
    const business = () => import('./Business.vue');
    function leaf(
        path: string,
        title: string,
        id?: string,
        logSource?: string,
        page?: PanelPage,
        platformTarget?: string,
    ) {
        const icon = markRaw((id && icons[id]) || LayoutGrid);
        const name = 'View:' + path;
        if (
            allowed.has(path) ||
            path === base + '/forgot-password' ||
            path === entry ||
            !path.startsWith(base + '/')
        )
            throw new Error('后台路由配置冲突');
        if (allowed.size === 0) home.value = path;
        allowed.add(path);
        let view = id ? business : (page?.load ?? workspace);
        if (platformTarget) view = () => import('./PlatformPage.vue');
        routes.push({
            path,
            name,
            component:
                id === 'enrollment' ? () => import('./Enrollment.vue') : view,
            meta: {
                title,
                icon,
                module: id,
                platformTarget,
                logSource,
                affixTab: path === home.value,
                keepAlive: false,
            },
        });
        return { path, name: title, icon };
    }
    if (!limited.value) {
        for (const m of menus.value) {
            const page = pageFor(
                pages,
                m.path,
                base,
                panel.id,
                permissions.value,
                panel.modules?.extensions !== false,
            );
            if (page !== false)
                nav.push(leaf(m.path, m.title, undefined, undefined, page));
        }
        if (nav.length === 0) nav.push(leaf(base + '/home', 'menu.home'));
    }
    if (limited.value)
        leaf(
            base + '/_/enrollment',
            'business.googleTwoFactorAuthentication',
            'enrollment',
        );
    function group(
        id: string,
        name: string,
        icon: Component,
        items: readonly { id: string; label: string }[],
    ) {
        const visible = me.value?.navigation;
        if (visible) {
            items = visible.filter((v) => items.some((m) => m.id === v.id));
        }
        if (items.length === 0) return;
        const path = base + '/_/' + id;
        const children = items.map((m) =>
            leaf(path + '/' + m.id, m.label, m.id),
        );
        const menu = { name, path, icon: markRaw(icon), children };
        nav.push(menu);
    }
    group('access', 'menu.access', UserRoundPen, [
        ...modulesAllowed.value.filter((m) => m.id === 'users'),
        ...allowedSecurity.value.filter((m) => m.id === 'devices'),
    ]);
    group(
        'system',
        'menu.system',
        Settings,
        modulesAllowed.value.filter((m) => m.id === 'settings'),
    );
    const logs = allowedSecurity.value.filter(
        (m) => m.id === 'operation' || m.id === 'login',
    );
    if (logs.length > 0) {
        const sources = (me.value?.log_sources ?? []).map((s) => s.id);
        const children = sources.map((source) => {
            const remote = source !== panel.id;
            const path = base + '/_/audit' + (remote ? '/' + source : '');
            const key = 'audit_' + source.replaceAll('-', '_');
            const name = 'menu.panel_' + key;
            return {
                name,
                path,
                icon: markRaw(InspectionPanel),
                children: logs
                    .filter((m) =>
                        permissions.value.includes(
                            'admin.audit.' + source + '.' + m.id,
                        ),
                    )
                    .map((m) =>
                        leaf(
                            path + '/' + m.id,
                            remote ? 'menu.' + key + '_' + m.id : m.label,
                            m.id,
                            remote ? source : undefined,
                        ),
                    ),
            };
        });
        nav.push({
            name: 'menu.logs',
            path: base + '/_/logs',
            icon: markRaw(BookOpenText),
            children: [
                ...children.filter((c) => c.children.length),
                ...(logs.some((m) => m.id === 'login') &&
                permissions.value.includes('admin.manage.blacklist.read')
                    ? [
                          leaf(
                              base + '/_/logs/blacklist',
                              'menu.blacklist',
                              'blacklist',
                          ),
                      ]
                    : []),
            ],
        });
    }
    if (!limited.value && panel.id === 'admin' && me.value?.super_admin) {
        const path = base + '/platform';
        const groups: MenuRecordRaw[] = [];
        for (const fn of functions) {
            const groupPath = path + '/' + fn;
            if (fn === 'settings') {
                if (
                    me.value.platform?.some(
                        (p) => p.id === 'admin' && p.functions.includes(fn),
                    )
                ) {
                    const children = [
                        leaf(
                            groupPath + '/general',
                            'business.generalSettings',
                            fn,
                            undefined,
                            undefined,
                            'admin',
                        ),
                    ];
                    if (permissions.value.includes('admin.manage.smtp.read')) {
                        children.push(
                            leaf(
                                groupPath + '/mail',
                                'business.smtpSettings',
                                'smtp',
                                undefined,
                                undefined,
                                'admin',
                            ),
                        );
                    }
                    if (
                        me.value.platform?.some(
                            (p) => p.id === 'admin' && p.captcha,
                        ) &&
                        permissions.value.includes('admin.manage.security.read')
                    ) {
                        children.push(
                            leaf(
                                groupPath + '/captcha',
                                'business.behaviorCaptcha',
                                'captcha',
                                undefined,
                                undefined,
                                'admin',
                            ),
                        );
                    }
                    if (
                        permissions.value.includes('admin.manage.security.read')
                    ) {
                        children.push(
                            leaf(
                                groupPath + '/security',
                                'business.securityCenter',
                                'securityCenter',
                                undefined,
                                undefined,
                                'admin',
                            ),
                        );
                    }
                    groups.push({
                        path: groupPath,
                        name: 'menu.configuration',
                        icon: markRaw(Settings),
                        children: children.map((item) => ({
                            ...item,
                            icon: markRaw(Circle),
                        })),
                    });
                }
                continue;
            }
            const children = (me.value.platform ?? [])
                .filter((target) => target.functions.includes(fn))
                .map((target) => {
                    const key = target.id.replaceAll('-', '_');
                    const item = leaf(
                        groupPath + '/' + target.id,
                        'menu.platform_' + fn + '_' + key,
                        fn,
                        undefined,
                        undefined,
                        target.id,
                    );
                    return {
                        ...item,
                        name: 'menu.source_audit_' + key,
                        icon: markRaw(
                            target.id === 'admin' ? Circle : InspectionPanel,
                        ),
                    };
                });
            if (children.length > 0)
                groups.push({
                    path: groupPath,
                    name: 'menu.' + fn,
                    icon: markRaw(icons[fn] ?? LayoutGrid),
                    children,
                });
        }
        if (groups.length > 0)
            nav.push({
                path,
                name: 'menu.platform',
                icon: markRaw(Settings),
                children: groups,
            });
    }
    for (const route of routes) remove.push(router.addRoute('Shell', route));
    access.setAccessCodes([...permissions.value]);
    access.setAccessMenus(nav);
    access.setAccessRoutes(routes);
    access.setIsAccessChecked(true);
    if (target === base + '/platform/settings' && panel.id === 'admin')
        target += '/general';
    const fallback = refresh && allowed.has(prev) ? prev : home.value;
    await router.replace({
        path: target && allowed.has(target) ? target : fallback,
        force: true,
    });
}
