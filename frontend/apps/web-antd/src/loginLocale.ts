import { computed } from 'vue';

import { $t } from '@vben/locales';

import { panel } from './panel';
export const loginName = computed(() =>
    panel.id === 'admin' && panel.name === '总后台'
        ? $t('access.admin')
        : panel.name,
);
export const loginTitle = computed(() =>
    $t('access.loginTitle', { name: loginName.value }),
);
