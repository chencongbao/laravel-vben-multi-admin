import { panelId } from 'virtual:panel-extension';
type Panel = {
    api_prefix: string;
    brand?: string;
    color?: string;
    default_locale?: string;
    id: string;
    locales?: string[];
    login_captcha?: boolean;
    logo?: string;
    modules?: Partial<
        Record<
            | 'devices'
            | 'extensions'
            | 'google_auth'
            | 'logs'
            | 'management'
            | 'password_reset'
            | 'profile'
            | 'settings',
            boolean
        >
    >;
    name: string;
    path: string;
};
const raw =
    document.querySelector<HTMLMetaElement>('meta[name="panel"]')?.content;
if (!raw) throw new Error('请通过后台入口访问');
export const panel = JSON.parse(raw) as Panel;
const path = location.pathname;
if (panel.id !== panelId) throw new Error('Invalid panel build');
if (path !== panel.path && !path.startsWith(panel.path + '/'))
    throw new Error('入口配置不一致');

export const base = panel.path;
