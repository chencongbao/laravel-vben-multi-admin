<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';

import { $t } from '@vben/locales';

import { Select } from 'ant-design-vue';

import Business from './Business.vue';
import { me } from './session';
const route = useRoute();
const target = computed(() =>
    me.value?.platform?.find((p) => p.id === route.meta.platformTarget),
);
const multiple = computed(
    () =>
        ['roles', 'settings'].includes(String(route.meta.module)) &&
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
    <div v-if="target">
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
