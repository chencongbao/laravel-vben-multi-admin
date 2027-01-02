import type { PlatformTarget } from './platform';

import { computed, ref } from 'vue';

import { $t } from '@vben/locales';

import { activeLocale } from './languages';
import { panel } from './panel';
import { validRequest } from './requestContract';
import { activate, resetNavigation } from './router';
const limited = ref(false);
const otp = ref('');
const success = ref('');
const error = ref('');
const password = ref('');
const pending = ref(false);
const username = ref('');
export type LogSource = { id: string };
type Navigation = { id: string; label: string; position: number }[];
type Labels = Record<
    string,
    { menu: Record<string, string>; permission: Record<string, string> }
>;
const me = ref<{
    account: string;
    labels?: Labels;
    log_sources?: LogSource[];
    name: string;
    navigation?: Navigation;
    panel: string;
    platform?: PlatformTarget[];
    super_admin?: boolean;
    welcome?: null | string;
}>();
const menus = ref<{ path: string; title: string }[]>([]);
const permissions = ref<string[]>([]);
const modules = [
    { id: 'settings', label: 'menu.settings' },
    { id: 'users', label: 'menu.users' },
    { id: 'roles', label: 'menu.roles' },
    { id: 'permissions', label: 'menu.permissions' },
    { id: 'menus', label: 'menu.menus' },
] as const;
const modulesAllowed = computed(() =>
    modules.filter((m) =>
        permissions.value.includes(
            me.value?.panel + '.manage.' + m.id + '.read',
        ),
    ),
);
const securityTabs = [
    { id: 'devices', label: 'menu.devices', grant: 'devices' },
    { id: 'operation', label: 'menu.operation', grant: 'operation_logs' },
    { id: 'login', label: 'menu.login', grant: 'login_logs' },
] as const;
const allowedSecurity = computed(() =>
    securityTabs.filter(
        (t) =>
            !limited.value &&
            (t.id === 'devices'
                ? permissions.value.includes(
                      me.value?.panel + '.manage.devices.read',
                  )
                : panel.id === 'admin' &&
                  permissions.value.some(
                      (k) =>
                          k.startsWith('admin.audit.') &&
                          k.endsWith('.' + t.id),
                  )),
    ),
);
function signedOut(msg: string) {
    clearSession();
    success.value = msg;
    error.value = '';
}
const sessionKey = 'vma:session:' + panel.id + ':' + panel.path;
export const locked = ref(false);
export const unlockOtp = ref(false);
let returnPath = '';
let nonce = '';
let epoch = 0;
function clearSession() {
    epoch++;
    locked.value = false;
    unlockOtp.value = false;
    returnPath = '';
    limited.value = false;
    otp.value = '';
    me.value = undefined;
    resetNavigation();

    nonce = '';
    try {
        sessionStorage.removeItem(sessionKey);
    } catch {}
    password.value = '';
    username.value = '';
    permissions.value = [];
    menus.value = [];
}
async function refresh() {
    const now = epoch;
    try {
        const a = await api<string[]>('permissions');
        if (now !== epoch) return;
        const b = await api<{ path: string; title: string }[]>('menus');
        if (now === epoch) {
            const previous = JSON.stringify([
                permissions.value,
                menus.value,
                me.value?.platform,
                me.value?.navigation,
                me.value?.log_sources,
                me.value?.super_admin,
            ]);
            if (panel.id === 'admin' && me.value) {
                const info = await api<{
                    labels?: Labels;
                    log_sources?: LogSource[];
                    navigation?: Navigation;
                    platform?: PlatformTarget[];
                    super_admin?: boolean;
                    welcome?: null | string;
                }>('me');
                if (now !== epoch || !me.value) return;
                me.value.super_admin = info.super_admin;
                me.value.welcome = info.welcome;
                me.value.platform = info.platform;
                me.value.navigation = info.navigation;
                me.value.labels = info.labels;
                me.value.log_sources = info.log_sources;
            }
            if (
                previous ===
                JSON.stringify([
                    a,
                    b,
                    me.value?.platform,
                    me.value?.navigation,
                    me.value?.log_sources,
                    me.value?.super_admin,
                ])
            )
                return;
            permissions.value = a;
            menus.value = b;
            await activate(true);
        }
    } catch {
        if (now === epoch) {
            clearSession();
            error.value = $t('business.signInAgain');
        }
    }
}
async function api<T>(
    endpoint: string,
    body?: object,
    signal?: AbortSignal,
    target?: { id: string; scope?: string },
): Promise<T> {
    const now = epoch;
    if (!validRequest(endpoint, body))
        throw new Error($t('business.invalidInput'));
    const res = await fetch(panel.api_prefix + '/' + endpoint, {
        signal,
        method: body ? 'POST' : 'GET',
        credentials: 'same-origin',
        redirect: 'error',
        headers: {
            ...(target
                ? {
                      'X-VMA-Target': target.id,
                      'X-VMA-Scope': target.scope ?? '',
                  }
                : {}),
            Accept: 'application/json',
            'Accept-Language': activeLocale.value,
            'Content-Type': 'application/json',
            'X-VMA-Session': nonce || 'start',
        },
        body: body ? JSON.stringify(body) : undefined,
    }).catch(() => {
        throw new Error($t('business.networkError'));
    });
    if (now !== epoch) throw new Error($t('business.sessionChanged'));
    if (!res.ok) {
        let denied = endpoint.startsWith('security/')
            ? 'verificationFailed'
            : 'forbidden';
        if (endpoint === 'security/unlock') {
            denied = unlockOtp.value ? 'invalidCredentials' : 'invalidPassword';
        }
        const errors: Record<number, string> = {
            401: 'retryLogin',
            403: denied,
            409: 'conflict',
            422: 'invalidInput',
            428: 'expired',
            429: 'limited',
            502: 'delivery',
        };
        let msg = $t('business.' + (errors[res.status] ?? 'unavailable'));
        if (
            res.status === 403 ||
            (endpoint === 'blacklist/block' && [409, 422].includes(res.status))
        ) {
            const detail = await res.json().catch(() => null);
            if (now !== epoch) throw new Error($t('business.sessionChanged'));
            if (
                [
                    'already_blocked',
                    'binding_ip_required',
                    'self_block',
                ].includes(detail?.code) &&
                typeof detail.message === 'string'
            )
                msg = detail.message;
        }
        if (res.status === 423 && !locked.value) {
            location.reload();
            throw new Error($t('business.locked'));
        }
        if (res.status === 401 && endpoint !== 'login' && nonce) {
            const detail = await res.json().catch(() => null);
            if (now !== epoch) throw new Error($t('business.sessionChanged'));
            const expired =
                ['session_ip_changed', 'session_replaced'].includes(
                    detail?.code,
                ) && typeof detail.message === 'string'
                    ? detail.message
                    : $t('business.sessionExpired');
            clearSession();
            error.value = expired;
            throw new Error(expired);
        }
        if (
            res.status === 403 &&
            (endpoint.startsWith('manage/') ||
                endpoint.startsWith('logs/') ||
                endpoint.startsWith('business/'))
        )
            void refresh();
        throw Object.assign(new Error(msg), { status: res.status });
    }
    const data = await res.json();
    if (now !== epoch) throw new Error($t('business.sessionChanged'));
    return data;
}
async function loadSession(target?: string) {
    const info = await api<{
        account: string;
        enrollment_required: boolean;
        labels?: Labels;
        locked?: boolean;
        log_sources?: LogSource[];
        name: string;
        navigation?: Navigation;
        otp_required?: boolean;
        panel: string;
        path: string;
        platform?: PlatformTarget[];
        username: string;
        welcome?: null | string;
    }>('me');
    if (info.panel !== panel.id || info.path !== panel.path)
        throw new Error($t('business.wrongEntry'));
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
        menus.value = await api('menus');
        permissions.value = await api('permissions');
    }
    me.value = info;
    await activate(false, target);
}
export async function lockScreen() {
    const result = await api<{ otp_required: boolean }>('security/lock', {});
    returnPath = location.pathname;
    unlockOtp.value = result.otp_required;
    locked.value = true;
    error.value = '';
}
export async function unlockScreen(pass: string, code: string) {
    await api('security/unlock', {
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
        nonce = sessionStorage.getItem(sessionKey) || '';
    } catch {
        return;
    }
    if (!nonce) return;
    try {
        await loadSession(location.pathname);
    } catch (error_) {
        clearSession();
        error.value =
            error_ instanceof Error
                ? error_.message
                : $t('business.signInAgain');
    }
}
async function login(proof = '', askOtp?: (qr?: string) => Promise<string>) {
    success.value = '';
    if (pending.value) return;
    pending.value = true;
    error.value = '';
    try {
        const attempt = (captcha_token: string, code: string) =>
            api<{ otp_challenge?: string; qr?: string; session_key?: string }>(
                'login',
                {
                    username: username.value,
                    password: password.value,
                    ...(captcha_token ? { captcha_token } : {}),
                    ...(code ? { otp: code } : {}),
                },
            );
        let result = await attempt(proof, otp.value);
        if (result.otp_challenge && askOtp) {
            const code = await askOtp(result.qr);
            if (!code) return false;
            result = await attempt(result.otp_challenge, code);
        }
        if (!result.session_key) throw new Error($t('business.signInAgain'));
        nonce = result.session_key;
        sessionStorage.setItem(sessionKey, nonce);
        await loadSession();
        return true;
    } catch (error_) {
        if (nonce) await api('logout', {}).catch(() => {});
        clearSession();
        error.value =
            error_ instanceof Error
                ? error_.message
                : $t('business.signInFailed');
    } finally {
        pending.value = false;
        password.value = '';
        otp.value = '';
    }
}
async function logout() {
    pending.value = true;
    try {
        await api('logout', {});
    } catch {
        error.value = $t('business.signOutFailed');
        return;
    } finally {
        pending.value = false;
    }
    clearSession();
}
export {
    allowedSecurity,
    api,
    error,
    limited,
    login,
    logout,
    me,
    menus,
    modulesAllowed,
    otp,
    password,
    pending,
    permissions,
    refresh,
    signedOut,
    success,
    username,
};
