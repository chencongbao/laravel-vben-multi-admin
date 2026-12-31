import { createRouter, createWebHistory, type RouteRecordRaw } from "vue-router";
import { markRaw, ref, type Component } from "vue";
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
                    meta: { title: "找回密码" },
                },
                {
                    path: "",
                    name: "Login",
                    component: () => import("./Login.vue"),
                    meta: { title: "登录" },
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
router.afterEach((to) => {
    document.title = String(to.meta.title || "") + " · " + brandName.value;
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
export async function activate(refresh = false) {
    const prev = router.currentRoute.value.path;
    const access = useAccessStore();
    const nav: MenuRecordRaw[] = [];
    const routes: RouteRecordRaw[] = [];
    clearRoutes();
    const workspace = () => import("./Workspace.vue");
    const business = () => import("./Business.vue");
    function leaf(path: string, title: string, id?: string) {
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
            meta: { title, icon, module: id, affixTab: path === home.value, keepAlive: false },
        });
        return { path, name: title, icon };
    }
    if (!limited.value) {
        for (const m of menus.value) nav.push(leaf(m.path, m.title));
        if (!nav.length) nav.push(leaf(base + "/home", "个人首页"));
    }
    leaf(profilePath, "个人中心", "profile");
    function group(
        id: string,
        name: string,
        icon: Component,
        items: readonly { id: string; label: string }[],
    ) {
        if (!items.length) return;
        const path = base + "/_/" + id;
        const children = items.map((m) => leaf(path + "/" + m.id, m.label, m.id));
        nav.push({ name, path, icon: markRaw(icon), children });
    }
    group("access", "用户与权限", UserRoundPen, [
        ...modulesAllowed.value.filter((m) => !["settings", "dictionary"].includes(m.id)),
        ...allowedSecurity.value.filter((m) => m.id === "devices"),
    ]);
    group(
        "system",
        "系统管理",
        Settings,
        modulesAllowed.value.filter((m) => ["settings", "dictionary"].includes(m.id)),
    );
    group(
        "audit",
        "审计日志",
        InspectionPanel,
        allowedSecurity.value.filter((m) => m.id !== "devices"),
    );
    for (const route of routes) remove.push(router.addRoute("Shell", route));
    access.setAccessCodes([...permissions.value]);
    access.setAccessMenus(nav);
    access.setAccessRoutes(routes);
    access.setIsAccessChecked(true);
    await router.replace({ path: refresh && allowed.has(prev) ? prev : home.value, force: true });
}
