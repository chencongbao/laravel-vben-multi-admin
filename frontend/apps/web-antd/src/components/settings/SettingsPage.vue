<script setup lang="ts">
import { Tabs } from 'ant-design-vue';

defineProps<{
    busy?: boolean;
    embedded?: boolean;
    tabs?: { key: string; label: string }[];
    title?: string;
}>();
const active = defineModel<string>('active', { default: '' });
</script>
<template>
    <header
        v-if="title"
        class="card-box mb-3 flex flex-wrap items-center justify-between gap-3 px-5 py-4"
    >
        <h2 class="text-lg font-semibold">{{ title }}</h2>
        <slot name="actions"></slot>
    </header>
    <section
        class="card-box grid min-w-0 grid-cols-1 gap-[18px]"
        :class="[
            embedded ? 'mt-3 max-w-[960px] p-5' : 'px-4 pb-6 sm:px-[22px]',
            { 'pt-5': !tabs?.length },
        ]"
    >
        <Tabs
            v-if="tabs?.length"
            v-model:active-key="active"
            class="settings-tabs min-w-0"
        >
            <template v-if="$slots.tabActions" #rightExtra>
                <slot name="tabActions"></slot>
            </template>
            <Tabs.TabPane
                v-for="item in tabs"
                :key="item.key"
                :disabled="busy"
                :tab="item.label"
            />
        </Tabs>
        <slot></slot>
    </section>
</template>
<style scoped>
.settings-tabs :deep(.ant-tabs-nav) {
    margin-bottom: 0;
}
</style>
