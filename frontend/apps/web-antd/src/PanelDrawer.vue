<script setup lang="ts">
import { watch } from 'vue';

import { useVbenDrawer } from '@vben/common-ui';

import PanelTitle from './components/PanelTitle.vue';
const props = defineProps<{ busy?: boolean; open: boolean; title: string }>();
const emit = defineEmits<{ close: [] }>();
const [Drawer, drawer] = useVbenDrawer({
    closable: false,
    headerClass: 'px-4 py-3',
    footer: false,
    destroyOnClose: true,
    class: 'w-full sm:w-[460px]',
    onBeforeClose: () => !props.open || !props.busy,
    onOpenChange(open) {
        if (!open && props.open) emit('close');
    },
});
watch(
    () => props.open,
    (open) => {
        if (open) drawer.open();
        else void drawer.close();
    },
    { immediate: true },
);
</script>
<template>
    <Drawer :title="title">
        <template #extra>
            <PanelTitle :busy="busy" @close="drawer.close()" />
        </template>
        <slot v-if="open"></slot>
    </Drawer>
</template>
