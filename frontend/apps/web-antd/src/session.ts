import { computed, ref } from "vue";
import { $t } from "@vben/locales";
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
export type LogSource = { id: string };
type Navigation = { id: string; label: string; position: number }[];
type Labels = Record<string, { menu: Record<string, string>; permission: Record<string, string> }>;
const me = ref<{
    super_admin?: boolean;
    navigation?: Navigation;
    labels?: Labels;
    log_sources?: LogSource[];
    account: string;
    panel: string;
    name: string;
    welcome?: string | null;
}>();
const menus = ref<{ title: string; path: string }[]>([]);
const permissions = ref<string[]>([]);
const modules = [
    { id: "settings", label: "menu.settings" },
    { id: "dictionary", label: "menu.dictionary" },
    { id: "users", label: "menu.users" },
    { id: "roles", label: "menu.roles" },
    { id: "permissions", label: "menu.permissions" },
    { id: "menus", label: "menu.menus" },
] as const;
const modulesAllowed = computed(() =>
    modules.filter((m) =>
        permissions.value.includes(me.value?.panel + ".manage." + m.id + ".read"),
    ),
);
const securityTabs = [
    { id: "devices", label: "menu.devices", grant: "devices" },
    { id: "operation", label: "menu.operation", grant: "operation_logs" },
    { id: "login", label: "menu.login", grant: "login_logs" },
] as const;
const allowedSecurity = computed(() =>
    securityTabs.filter(
        (t) =>
            !limited.value &&
            (t.id === "devices"
                ? permissions.value.includes(me.value?.panel + ".manage.devices.read")
                : panel.id === "admin" &&
                  permissions.value.some(
                      (k) => k.startsWith("admin.audit.") && k.endsWith("." + t.id),
                  )),
    ),
);
function signedOut(msg: string) {
    clearSession();
    success.value = msg;
    error.value = "";
}
const sessionKey = "vma:session:" + panel.id + ":" + panel.path;
export const locked = ref(false),
    unlockOtp = ref(false);
let returnPath = "";
let nonce = "";
let epoch = 0;
function clearSession() {
    epoch++;
    locked.value = false;
    unlockOtp.value = false;
    returnPath = "";
    limited.value = false;
    otp.value = "";
    me.value = undefined;
    resetNavigation();

    nonce = "";
    try {
        sessionStorage.removeItem(sessionKey);
    } catch {}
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
            const previous = JSON.stringify([
                permissions.value,
                menus.value,
                me.value?.navigation,
                me.value?.log_sources,
            ]);
            if (panel.id === "admin" && me.value) {
                const info = await api<{
                    navigation?: Navigation;
                    labels?: Labels;
                    log_sources?: LogSource[];
                }>("me");
                if (now !== epoch || !me.value) return;
                me.value.navigation = info.navigation;
                me.value.labels = info.labels;
                me.value.log_sources = info.log_sources;
            }
            if (previous === JSON.stringify([a, b, me.value?.navigation, me.value?.log_sources]))
                return;
            permissions.value = a;
            menus.value = b;
            await activate(true);
        }
    } catch {
        if (now === epoch) {
            clearSession();
            error.value = $t("business.signInAgain");
        }
    }
}
async function api<T>(endpoint: string, body?: object): Promise<T> {
    const now = epoch;
    const res = await fetch(panel.api_prefix + "/" + endpoint, {
        method: body ? "POST" : "GET",
        credentials: "same-origin",
        redirect: "error",
        headers: {
            Accept: "application/json",
            "Accept-Language": english.value ? "en-US" : "zh-CN",
            "Content-Type": "application/json",
            "X-VMA-Session": nonce || "start",
        },
        body: body ? JSON.stringify(body) : undefined,
    }).catch(() => {
        throw Error($t("business.networkError"));
    });
    if (now !== epoch) throw new Error($t("business.sessionChanged"));
    if (!res.ok) {
        const denied =
            endpoint === "security/unlock"
                ? unlockOtp.value
                    ? "invalidCredentials"
                    : "invalidPassword"
                : endpoint.startsWith("security/")
                  ? "verificationFailed"
                  : "forbidden";
        const errors: Record<number, string> = {
            401: "retryLogin",
            403: denied,
            409: "conflict",
            422: "invalidInput",
            428: "expired",
            429: "limited",
            502: "delivery",
        };
        const msg = $t("business." + (errors[res.status] ?? "unavailable"));
        if (res.status === 423 && !locked.value) {
            location.reload();
            throw Error($t("business.locked"));
        }
        if (res.status === 401 && endpoint !== "login" && nonce) {
            const expired = $t("business.sessionExpired");
            clearSession();
            error.value = expired;
            throw new Error(expired);
        }
        if (res.status === 403 && (endpoint.startsWith("manage/") || endpoint.startsWith("logs/")))
            void refresh();
        throw Object.assign(new Error(msg), { status: res.status });
    }
    const data = await res.json();
    if (now !== epoch) throw new Error($t("business.sessionChanged"));
    return data;
}
async function loadSession(target?: string) {
    const info = await api<{
        navigation?: Navigation;
        labels?: Labels;
        log_sources?: LogSource[];
        locked?: boolean;
        otp_required?: boolean;
        username: string;
        name: string;
        account: string;
        panel: string;
        enrollment_required: boolean;
        path: string;
    }>("me");
    if (info.panel !== panel.id || info.path !== panel.path)
        throw new Error($t("business.wrongEntry"));
    username.value = info.username;
    if (info.locked) {
        returnPath = target || location.pathname;
        unlockOtp.value = !!info.otp_required;
        locked.value = true;
        return;
    }
    limited.value = info.enrollment_required;
    if (limited.value) menus.value = [];
    else {
        menus.value = await api("menus");
        permissions.value = await api("permissions");
    }
    me.value = info;
    await activate(false, target);
}
export async function lockScreen() {
    const result = await api<{ otp_required: boolean }>("security/lock", {});
    returnPath = location.pathname;
    unlockOtp.value = result.otp_required;
    locked.value = true;
    error.value = "";
}
export async function unlockScreen(pass: string, code: string) {
    await api("security/unlock", {
        login: username.value,
        password: pass,
        ...(unlockOtp.value ? { otp: code } : {}),
    });
    try {
        await loadSession(returnPath);
        locked.value = false;
    } catch {
        location.reload();
    }
}
export async function restoreSession() {
    try {
        nonce = sessionStorage.getItem(sessionKey) || "";
    } catch {
        return;
    }
    if (!nonce) return;
    try {
        await loadSession(location.pathname);
    } catch (e) {
        clearSession();
        error.value = e instanceof Error ? e.message : $t("business.signInAgain");
    }
}
async function login(proof = "", askOtp?: () => Promise<string>) {
    success.value = "";
    if (pending.value) return;
    pending.value = true;
    error.value = "";
    try {
        const attempt = (captcha_token: string, code: string) =>
            api<{ session_key?: string; otp_challenge?: string }>("login", {
                username: username.value,
                password: password.value,
                ...(captcha_token ? { captcha_token } : {}),
                ...(code ? { otp: code } : {}),
            });
        let result = await attempt(proof, otp.value);
        if (result.otp_challenge && askOtp) {
            const code = await askOtp();
            if (!code) return false;
            result = await attempt(result.otp_challenge, code);
        }
        if (!result.session_key) throw Error($t("business.signInAgain"));
        nonce = result.session_key;
        sessionStorage.setItem(sessionKey, nonce);
        await loadSession();
        return true;
    } catch (e) {
        if (nonce) await api("logout", {}).catch(() => {});
        clearSession();
        error.value = e instanceof Error ? e.message : $t("business.signInFailed");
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
        error.value = $t("business.signOutFailed");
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
