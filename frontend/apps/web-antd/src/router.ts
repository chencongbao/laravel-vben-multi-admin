import { createRouter, createWebHistory, type RouteRecordRaw } from "vue-router";
import { $t } from "@vben/locales";
import { watchEffect, markRaw, ref, type Component } from "vue";
import { useAccessStore, useTabbarStore } from "@vben/stores";
import {
    LayoutGrid,
    Settings,
    LockKeyhole,
    BookOpenText,
    UserRoundPen,
    List,
    InspectionPanel,
    Menu,
    Grid,
    PanelLeft,
    SquareCheckBig,
    MailCheck,
} from "@vben/icons";
import type { MenuRecordRaw } from "@vben/types";
import { base, panel, brandName } from "./panel";
import { me, menus, limited, modulesAllowed, allowedSecurity, permissions } from "./session";
const entry = base + "/login";
export const profilePath = base + "/_/profile";
export const home = ref(entry);
export const router = createRouter({
    history: createWebHistory(),
    routes: [
        {
            path: entry,
            component: () => import("./Auth.vue"),
            children: [
                {
                    path: base + "/forgot-password",
                    name: "ForgotPassword",
                    component: () => import("./Recovery.vue"),
                    meta: { title: "business.forgot" },
                },
                {
                    path: "",
                    name: "Login",
                    component: () => import("./Login.vue"),
                    meta: { title: "business.signIn" },
                },
            ],
        },
        {
            path: base,
            name: "Shell",
            component: () => import("./Layout.vue"),
            meta: { title: panel.name, hideInBreadcrumb: true },
            children: [],
        },
        { path: "/:pathMatch(.*)*", redirect: () => (me.value ? home.value : entry) },
    ],
});
router.beforeEach((to) => {
    if (!me.value) return to.name === "Login" || to.name === "ForgotPassword" || entry;
    if (to.name === "Login" || to.name === "Shell") return home.value;
    if (!allowed.has(to.path)) return home.value;
    if (to.hash || Object.keys(to.query).length) return to.path;
    return true;
});
watchEffect(() => {
    const title = router.currentRoute.value.meta.title;
    if (title) document.title = $t(String(title)) + " · " + brandName.value;
});
const icons: Record<string, Component> = {
    users: UserRoundPen,
    roles: Grid,
    permissions: SquareCheckBig,
    menus: Menu,
    settings: Settings,
    dictionary: BookOpenText,
    profile: LockKeyhole,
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
    const workspace = () => import("./Workspace.vue");
    const business = () => import("./Business.vue");
    function leaf(path: string, title: string, id?: string, logSource?: string) {
        const icon = markRaw((id && icons[id]) || LayoutGrid);
        const name = "View:" + path;
        if (
            allowed.has(path) ||
            path === base + "/forgot-password" ||
            path === entry ||
            !path.startsWith(base + "/")
        )
            throw new Error("后台路由配置冲突");
        if (!allowed.size) home.value = path;
        allowed.add(path);
        routes.push({
            path,
            name,
            component: id === "profile" ? () => import("./Profile.vue") : id ? business : workspace,
            meta: {
                title,
                icon,
                module: id,
                logSource,
                affixTab: path === home.value,
                keepAlive: false,
            },
        });
        return { path, name: title, icon };
    }
    if (!limited.value) {
        for (const m of menus.value) nav.push(leaf(m.path, m.title));
        if (!nav.length) nav.push(leaf(base + "/home", "menu.home"));
    }
    leaf(profilePath, "menu.profile", "profile");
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
        if (!items.length) return;
        const path = base + "/_/" + id;
        const children = items.map((m) => leaf(path + "/" + m.id, m.label, m.id));
        const menu = { name, path, icon: markRaw(icon), children };
        nav.push(menu);
    }
    group("access", "menu.access", UserRoundPen, [
        ...modulesAllowed.value.filter((m) => !["settings", "dictionary"].includes(m.id)),
        ...allowedSecurity.value.filter((m) => m.id === "devices"),
    ]);
    group(
        "system",
        "menu.system",
        Settings,
        modulesAllowed.value.filter((m) => ["settings", "dictionary"].includes(m.id)),
    );
    const logs = allowedSecurity.value.filter((m) => m.id === "operation" || m.id === "login");
    if (logs.length) {
        const sources = (me.value?.log_sources ?? []).map((s) => s.id);
        const children = sources.map((source) => {
            const remote = source !== panel.id;
            const path = base + "/_/audit" + (remote ? "/" + source : "");
            const key = "audit_" + source.replaceAll("-", "_");
            const name = "menu.panel_" + key;
            return {
                name,
                path,
                icon: markRaw(InspectionPanel),
                children: logs
                    .filter((m) => permissions.value.includes("admin.audit." + source + "." + m.id))
                    .map((m) =>
                        leaf(
                            path + "/" + m.id,
                            remote ? "menu." + key + "_" + m.id : m.label,
                            m.id,
                            remote ? source : undefined,
                        ),
                    ),
            };
        });
        nav.push({
            name: "menu.logs",
            path: base + "/_/logs",
            icon: markRaw(BookOpenText),
            children: children.filter((c) => c.children.length),
        });
    }
    for (const route of routes) remove.push(router.addRoute("Shell", route));
    access.setAccessCodes([...permissions.value]);
    access.setAccessMenus(nav);
    access.setAccessRoutes(routes);
    access.setIsAccessChecked(true);
    await router.replace({
        path:
            target && allowed.has(target)
                ? target
                : refresh && allowed.has(prev)
                  ? prev
                  : home.value,
        force: true,
    });
}
