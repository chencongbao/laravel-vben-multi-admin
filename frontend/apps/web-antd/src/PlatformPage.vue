<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';

import { $t } from '@vben/locales';

import { Select } from 'ant-design-vue';

import Business from './Business.vue';
import Operations from './Operations.vue';
import { api, me, permissions, refresh } from './session';
const globalApi: typeof api = (endpoint, body, signal) =>
    api(endpoint, body, signal, { id: 'admin', scope: 'global' });
const route = useRoute();
const target = computed(() =>
    me.value?.platform?.find((p) => p.id === route.meta.platformTarget),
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
            @saved="refresh"
        />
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
