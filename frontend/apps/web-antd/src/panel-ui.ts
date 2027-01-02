import { $t } from '@vben/locales';

import { panel } from './metadata';
import { api, limited, locked, me, permissions } from './session';

export {
    AutoRefresh,
    BatchActions,
    ListField,
    ListPage,
    ListTable,
    TableActions,
} from './components/list';
export { activeLocale } from './languages';
export { Page } from '@vben/common-ui';
export { $t } from '@vben/locales';

export function can(permission: string) {
    return (
        me.value?.panel === panel.id &&
        !locked.value &&
        !limited.value &&
        panel.modules?.extensions !== false &&
        permissions.value.includes(panel.id + '.' + permission)
    );
}

export async function businessApi<T>(
    permission: string,
    path: string,
    body?: object,
    signal?: AbortSignal,
) {
    if (!can(permission) || !/^[a-z][a-z0-9-]*(\/[a-z0-9-]+)*$/.test(path))
        throw new Error($t('business.forbidden'));
    return api<T>('business/' + path, body, signal);
}
