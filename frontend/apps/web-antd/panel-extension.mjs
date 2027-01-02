import { existsSync, lstatSync, readFileSync, realpathSync } from 'node:fs';
import { join, resolve, sep } from 'node:path';

const validKey = (value) =>
    typeof value === 'string' &&
    /^[a-zA-Z][a-zA-Z0-9_-]*$/.test(value) &&
    !['constructor', 'prototype'].includes(value);
function object(value) {
    if (!value || typeof value !== 'object' || Array.isArray(value))
        throw new Error('Expected panel configuration object');
    return value;
}
export function readExtension(root, id, languages, legacyRoot) {
    if (!/^[a-z][a-z0-9-]{0,47}$/.test(id)) throw new Error('Invalid panel id');
    const paths = [];
    const roots = [legacyRoot, root]
        .filter(Boolean)
        .map((folder) => resolve(folder));
    for (const folder of roots) {
        if (lstatSync(folder, { throwIfNoEntry: false })?.isSymbolicLink())
            throw new Error('Panel root symlink rejected');
    }
    function file(folder, name) {
        let path = folder;
        for (const part of [id, ...name.split('/')]) {
            if (!part || part === '.' || part === '..')
                throw new Error('Invalid panel path');
            path = join(path, part);
            if (lstatSync(path, { throwIfNoEntry: false })?.isSymbolicLink())
                throw new Error('Panel symlink rejected');
        }
        if (!existsSync(path)) return;
        if (!lstatSync(path).isFile()) throw new Error('Invalid panel file');
        paths.push(path);
        return path;
    }
    function find(name) {
        return roots
            .map((dir) => file(dir, name))
            .filter(Boolean)
            .at(-1);
    }
    function json(path, fallback) {
        return path ? JSON.parse(readFileSync(path, 'utf8')) : fallback;
    }
    const locales = {};
    for (const code of languages) {
        if (!/^[a-zA-Z0-9-]+$/.test(code)) throw new Error('Invalid locale');
        locales[code] = {};
        for (const group of [
            'menu',
            'business',
            'permissions',
            'captcha',
            'access',
            'pages',
        ]) {
            const values = {};
            for (const dir of roots) {
                const data = object(
                    json(
                        file(dir, 'locales/' + code + '/' + group + '.json'),
                        {},
                    ),
                );
                for (const [key, value] of Object.entries(data)) {
                    if (
                        !key.split('.').every(validKey) ||
                        typeof value !== 'string'
                    )
                        throw new Error('Invalid panel translation ' + key);
                    values[key] = value;
                }
            }
            locales[code][group] = values;
        }
    }
    const theme = object(json(find('theme.json'), {}));
    if (
        Object.keys(theme).some((k) => !['mode', 'colorPrimary'].includes(k)) ||
        ('mode' in theme && !['dark', 'light', 'auto'].includes(theme.mode)) ||
        ('colorPrimary' in theme &&
            !/^#[0-9a-fA-F]{6}$/.test(theme.colorPrimary))
    )
        throw new Error('Invalid panel theme');
    const routes = json(find('router.json'), []);
    if (!Array.isArray(routes)) throw new Error('Invalid panel router');
    const used = new Set(['login', 'forgot-password', 'home']);
    const pages = routes.map((row) => {
        const { path, permission, view } = object(row);
        const home = path === 'workspace' && !Object.hasOwn(row, 'permission');
        if (
            Object.keys(row).length !== (home ? 2 : 3) ||
            typeof path !== 'string' ||
            !/^[a-z0-9-]+(\/[a-z0-9-]+)*$/.test(path) ||
            used.has(path) ||
            (!home && (typeof permission !== 'string' ||
                !/^[a-z][a-z0-9._-]{0,99}$/.test(permission))) ||
            typeof view !== 'string' ||
            !/^([A-Za-z0-9_-]+\/)*[A-Za-z0-9_-]+\.vue$/.test(view)
        )
            throw new Error('Invalid panel route');
        used.add(path);
        const source = find('views/' + view);
        if (!source) throw new Error('Panel view missing: ' + view);
        return (
            '{path:' +
            JSON.stringify(path) +
            ',permission:' +
            JSON.stringify(permission) +
            ',load:()=>import(' +
            JSON.stringify(source) +
            ')}'
        );
    });
    const layout = find('Layout.vue');
    const code =
        'export const panelId=' +
        JSON.stringify(id) +
        ';export const theme=' +
        JSON.stringify(theme) +
        ';export const pages=[' +
        pages.join(',') +
        '];export const layout=' +
        (layout ? '()=>import(' + JSON.stringify(layout) + ')' : 'undefined');
    function guard(source) {
        if (source.startsWith('\0')) return;
        const raw = source.split('?')[0];
        if (!raw.startsWith('/')) return;
        const path = existsSync(raw) ? realpathSync(raw) : resolve(raw);
        for (const folder of roots) {
            const prefix =
                (existsSync(folder) ? realpathSync(folder) : folder) + sep;
            if (path.startsWith(prefix) && !path.startsWith(prefix + id + sep))
                throw new Error('Foreign panel import');
        }
    }
    return { code, locales, workspace: find('Workspace.vue'), paths, guard };
}
