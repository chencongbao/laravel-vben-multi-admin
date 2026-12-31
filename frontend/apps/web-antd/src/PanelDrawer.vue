<script setup lang="ts">
import { watch } from "vue";
import { useVbenDrawer } from "@vben/common-ui";
const props = defineProps<{ open: boolean; title: string; busy?: boolean }>();
const emit = defineEmits<{ close: [] }>();
const [Drawer, drawer] = useVbenDrawer({
    footer: false,
    destroyOnClose: true,
    class: "w-full sm:w-[460px]",
    onBeforeClose: () => !props.open || !props.busy,
    onOpenChange(open) {
        if (!open && props.open) emit("close");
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
    <Drawer :title="title"><slot v-if="open" /></Drawer>
</template>
