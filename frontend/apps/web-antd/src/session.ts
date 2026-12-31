import { computed, ref } from "vue";
import { english } from "./loginLocale";
import { panel } from "./panel";
import { activate, resetNavigation } from "./router";
const otp = ref(""),
    success = ref(""),
    limited = ref(false);
const username = ref(""),
    password = ref(""),
    error = ref(""),
    pending = ref(false);
const me = ref<{ account: string; panel: string; name: string; welcome?: string | null }>();
const menus = ref<{ title: string; path: string }[]>([]);
const permissions = ref<string[]>([]);
const modules = [
    { id: "settings", label: "系统设置" },
    { id: "dictionary", label: "数据字典" },
    { id: "users", label: "用户管理" },
    { id: "roles", label: "角色管理" },
    { id: "permissions", label: "权限管理" },
    { id: "menus", label: "菜单管理" },
] as const;
const modulesAllowed = computed(() =>
    modules.filter((m) =>
        permissions.value.includes(me.value?.panel + ".manage." + m.id + ".read"),
    ),
);
const securityTabs = [
    { id: "devices", label: "成员设备", grant: "devices" },
    { id: "login", label: "登录日志", grant: "login_logs" },
    { id: "operation", label: "操作日志", grant: "operation_logs" },
] as const;
const allowedSecurity = computed(() =>
    securityTabs.filter(
        (t) =>
            !limited.value &&
            permissions.value.includes(me.value?.panel + ".manage." + t.grant + ".read"),
    ),
);
function signedOut(msg: string) {
    clearSession();
    success.value = msg;
    error.value = "";
}
let token = "";
let epoch = 0;
function clearSession() {
    epoch++;
    limited.value = false;
    otp.value = "";
    me.value = undefined;
    resetNavigation();

    token = "";
    password.value = "";
    username.value = "";
    permissions.value = [];
    menus.value = [];
}
async function refresh() {
    const now = epoch;
    try {
        const a = await api<string[]>("permissions");
        if (now !== epoch) return;
        const b = await api<{ title: string; path: string }[]>("menus");
        if (now === epoch) {
            if (JSON.stringify([permissions.value, menus.value]) === JSON.stringify([a, b])) return;
            permissions.value = a;
            menus.value = b;
            await activate(true);
        }
    } catch {
        if (now === epoch) {
            clearSession();
            error.value = "请重新登录以确认权限";
        }
    }
}
async function api<T>(endpoint: string, body?: object): Promise<T> {
    const now = epoch;
    const res = await fetch(panel.api_prefix + "/" + endpoint, {
        method: body ? "POST" : "GET",
        credentials: "omit",
        redirect: "error",
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            ...(token ? { Authorization: "Bearer " + token } : {}),
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    if (now !== epoch) throw new Error("会话已切换");
    if (!res.ok) {
        const trace = res.headers.get("X-Request-Id");
        const errors: Record<number, string> = {
            401: "请检查后台入口、账号、密码和动态验证码。已使用的验证码不可重用",
            403: endpoint.startsWith("security/")
                ? "请核对密码和动态验证码，已使用的验证码不可重用"
                : "权限不足或对象不可操作",
            409: "表单已过期或编码重复，请关闭后重新查询",
            422: "字段格式错误或内容不可用",
            502: "邮件发送失败，请检查 SMTP 服务器、加密方式、授权码及发件人",
            429: "操作频繁，请稍后重试",
        };
        const loginErrors: Record<number, string> = {
            401: "Check your account, password and one-time code. Codes cannot be reused.",
            403: "Access denied",
            422: "Check your login details",
            502: "邮件发送失败，请检查 SMTP 服务器、加密方式、授权码及发件人",
            429: "Too many attempts. Please try again later.",
        };
        const msg =
            (english.value && (endpoint === "login" || res.status === 401)
                ? (loginErrors[res.status] ?? "Service unavailable")
                : (errors[res.status] ?? "服务暂不可用")) + (trace ? " · " + trace : "");
        if (res.status === 401 && me.value) {
            clearSession();
            error.value = msg;
        }
        if (res.status === 403 && (endpoint.startsWith("manage/") || endpoint.startsWith("logs/")))
            void refresh();
        throw new Error(msg);
    }
    const data = await res.json();
    if (now !== epoch) throw new Error("会话已切换");
    return data;
}
async function login() {
    success.value = "";
    if (pending.value) return;
    pending.value = true;
    error.value = "";
    try {
        token = (
            await api<{ token: string }>("login", {
                username: username.value,
                password: password.value,
                ...(otp.value ? { otp: otp.value } : {}),
            })
        ).token;
        const info = await api<{
            name: string;
            account: string;
            panel: string;
            enrollment_required: boolean;
            path: string;
        }>("me");
        if (info.panel !== panel.id || info.path !== panel.path) throw new Error("入口配置不一致");
        limited.value = info.enrollment_required;
        if (limited.value) menus.value = [];
        else {
            menus.value = await api("menus");
            permissions.value = await api("permissions");
        }
        me.value = info;
        await activate();
        return true;
    } catch (e) {
        if (token) await api("logout", {}).catch(() => {});
        clearSession();
        error.value = e instanceof Error ? e.message : "登录失败";
    } finally {
        pending.value = false;
        password.value = "";
        otp.value = "";
    }
}
async function logout() {
    pending.value = true;
    try {
        await api("logout", {});
    } catch {
        error.value = "会话撤销失败，请重试";
        return;
    } finally {
        pending.value = false;
    }
    clearSession();
}
export {
    api,
    me,
    limited,
    menus,
    permissions,
    modulesAllowed,
    allowedSecurity,
    refresh,
    username,
    password,
    otp,
    login,
    logout,
    pending,
    error,
    success,
    signedOut,
};
