<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';

import { Page, WorkbenchQuickNav } from '@vben/common-ui';
import { $t } from '@vben/locales';
import { useAccessStore } from '@vben/stores';

import custom from 'virtual:panel-workspace';

import { loginName } from './loginLocale';
import { brandName, logo } from './panel';
import { me, permissions, username } from './session';
const access = useAccessStore();
const route = useRoute();
const router = useRouter();
const colors = ['#1677ff', '#0d9488', '#7c55df', '#db8420'];
const groups = computed(() =>
    access.accessMenus
        .filter((m) => m.children?.length)
        .flatMap((m, i) => {
            const groups = m.children!.some((c) => c.children?.length)
                ? m.children!
                : [m];
            return groups.map((group) => ({
                name:
                    group === m
                        ? $t(m.name)
                        : $t(m.name) + ' / ' + $t(group.name),
                items: (group.children ?? []).map((c) => ({
                    title: $t(c.name),
                    icon: c.icon!,
                    url: c.path,
                    color: colors[i % colors.length],
                })),
            }));
        }),
);
function go(item: { url: string }) {
    void router.push(item.url);
}
</script>
<template>
    <Page v-if="me">
        <component
            v-if="custom"
            :is="custom"
            :account="me.account"
            :permissions="permissions"
            :path="route.path"
        />
        <template v-else>
            <div class="card-box flex items-center gap-5 p-6">
                <img :src="logo" class="size-14 rounded-xl" alt="" />
                <div>
                    <h1 class="text-xl font-semibold">
                        {{ me.welcome || $t('menu.welcome')
                        }}{{ $t('access.separator') }}{{ username }}
                    </h1>
                    <p class="mt-2 text-muted-foreground">
                        {{ brandName }} · {{ loginName }}
                    </p>
                </div>
            </div>
            <div class="quick-links mt-4 grid gap-4 lg:grid-cols-2">
                <WorkbenchQuickNav
                    v-for="g in groups"
                    :key="g.name"
                    :items="g.items"
                    :title="g.name"
                    @click="go"
                />
            </div>
        </template>
    </Page>
</template>

<style scoped>
.quick-links :deep(.group) {
    flex: 1 1 0;
    min-width: 88px;
    padding-block: 1.75rem;
    border-bottom: 0;
}

.quick-links :deep(.group:not(:last-child)) {
    border-right-width: 1px;
}

.quick-links :deep(.group:last-child) {
    border-right: 0;
}
</style>
