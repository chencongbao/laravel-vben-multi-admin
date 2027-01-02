<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';

import { $t } from '@vben/locales';

import { Select } from 'ant-design-vue';

import Business from './Business.vue';
import MailCenter from './MailCenter.vue';
import Operations from './Operations.vue';
import { providePlatform } from './platform';
import SecurityCenter from './SecurityCenter.vue';
import SecuritySettings from './SecuritySettings.vue';
import { api, me, permissions } from './session';
// A welcome edit does not change grants. Only reload the effective value.
async function updateWelcome() {
    const current = me.value;
    if (!current) return;
    const info = await api<{ welcome?: null | string }>('me').catch(() => null);
    if (info && current === me.value) current.welcome = info.welcome;
}
const route = useRoute();
const target = computed(() =>
    me.value?.platform?.find((p) => p.id === route.meta.platformTarget),
);
const globalApi = providePlatform(
    ['captcha', 'securityCenter'].includes(String(route.meta.module))
        ? undefined
        : target.value,
    'global',
);
const multiple = computed(
    () =>
        route.meta.module === 'roles' &&
        (target.value?.subjects.length ?? 0) > 1,
);
const scope = ref<string>();
watch(
    () => [route.path, JSON.stringify(target.value?.subjects)].join('|'),
    () => {
        scope.value = multiple.value
            ? undefined
            : target.value?.subjects[0]?.value;
    },
    { immediate: true },
);
</script>
<template>
    <div v-if="target && route.meta.module === 'settings'" class="p-4">
        <Operations
            global-settings
            resource="settings"
            panel="admin"
            :grants="permissions"
            :api="globalApi"
            @saved="updateWelcome"
        />
    </div>
    <div v-else-if="target && route.meta.module === 'smtp'" class="p-4">
        <MailCenter
            v-if="permissions.includes('admin.manage.smtp.read')"
            smtp
        />
    </div>
    <div v-else-if="target && route.meta.module === 'captcha'" class="p-4">
        <SecuritySettings
            v-if="
                target.captcha &&
                permissions.includes('admin.manage.security.read')
            "
            captcha-only
        />
    </div>
    <div
        v-else-if="
            target && route.meta.module === 'securityCenter' && me?.super_admin
        "
        class="p-4"
    >
        <SecurityCenter />
    </div>
    <div v-else-if="target">
        <div class="flex flex-wrap items-center gap-3 px-4 pt-4 font-medium">
            {{ $t(String(route.meta.title)) }}
            <Select
                v-if="multiple"
                v-model:value="scope"
                class="min-w-52"
                :placeholder="$t('menu.chooseOrganization')"
                :options="target.subjects"
            />
        </div>
        <Business
            v-if="scope"
            :key="route.path + scope"
            :target="target"
            :scope="scope"
        />
    </div>
</template>
