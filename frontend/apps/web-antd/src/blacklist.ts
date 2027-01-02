import { computed } from 'vue';

import { $t } from '@vben/locales';

import { me, permissions } from './session';
export const bt = (k: string) => $t('business.block_' + k);
export const canBlock = (verb: string) =>
    permissions.value.includes('admin.manage.blacklist.' + verb);
export const sources = computed(() =>
    (me.value?.log_sources ?? [])
        .filter((p) =>
            permissions.value.includes('admin.audit.' + p.id + '.login'),
        )
        .map((p) => ({ value: p.id, label: sourceName(p.id) })),
);
export const sourceName = (id: string) =>
    id === '*'
        ? bt('global')
        : $t('menu.source_audit_' + id.replaceAll('-', '_'));
