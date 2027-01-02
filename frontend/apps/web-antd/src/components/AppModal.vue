<script setup lang="ts">
import { computed, ref, watch } from 'vue';

import { $t } from '@vben/locales';

import { Modal } from 'ant-design-vue';

import PanelTitle from './PanelTitle.vue';

const props = withDefaults(
    defineProps<{
        beforeClose?: () => boolean | Promise<boolean>;
        footer?: boolean;
        fullscreen?: boolean;
        loading?: boolean;
        okButtonProps?: { danger?: boolean; disabled?: boolean };
        okText?: string;
        open: boolean;
        size?: keyof typeof widths;
        title?: string;
        width?: number;
        zIndex?: number;
    }>(),
    {
        size: 'default',
        footer: true,
        beforeClose: undefined,
        okButtonProps: undefined,
        okText: undefined,
        title: undefined,
        width: undefined,
        zIndex: undefined,
    },
);
const emit = defineEmits<{
    close: [];
    confirm: [];
    'update:open': [value: boolean];
}>();
const widths = {
    small: 460,
    default: 600,
    medium: 800,
    large: 1100,
    wide: '85vw',
    fullscreen: '100vw',
};
const expanded = ref(false);
const checking = ref(false);
const busy = computed(() => props.loading || checking.value);
const full = computed(() => expanded.value || props.size === 'fullscreen');
let generation = 0;
watch(
    () => props.open,
    () => {
        generation++;
        expanded.value = false;
        checking.value = false;
    },
);
async function close() {
    if (busy.value || !props.open) return;
    const current = generation;
    checking.value = true;
    try {
        if (props.beforeClose && !(await props.beforeClose())) return;
        if (current !== generation || props.loading) return;
        emit('update:open', false);
        emit('close');
    } finally {
        if (current === generation) checking.value = false;
    }
}
</script>
<template>
    <Modal
        :open="open"
        :centered="!full"
        :width="full ? '100vw' : (width ?? widths[size])"
        :wrap-class-name="
            [
                'app-modal',
                `app-modal-${size}`,
                full ? 'app-modal-full' : '',
            ].join(' ')
        "
        :closable="false"
        :mask-closable="false"
        :keyboard="!busy"
        destroy-on-close
        :z-index="zIndex"
        :footer="footer ? undefined : null"
        :confirm-loading="loading"
        :cancel-button-props="{ disabled: busy }"
        :ok-button-props="{
            ...okButtonProps,
            disabled: busy || okButtonProps?.disabled,
        }"
        :ok-text="okText || $t('business.save')"
        :cancel-text="$t('business.cancel')"
        @cancel="close"
        @ok="!busy && !okButtonProps?.disabled && emit('confirm')"
    >
        <template #title>
            <PanelTitle
                :expandable="fullscreen && size !== 'fullscreen'"
                :full="full"
                :busy="busy"
                @close="close"
                @toggle="expanded = !expanded"
            >
                <slot name="title">{{ title }}</slot>
            </PanelTitle>
        </template>
        <slot></slot>
        <template v-if="footer && $slots.footer" #footer>
            <slot name="footer"></slot>
        </template>
    </Modal>
</template>
<style>
.app-modal .ant-modal {
    padding-bottom: 0;
}

.app-modal .ant-modal-content {
    display: flex;
    flex-direction: column;
    max-height: calc(100dvh - 40px);
}

.app-modal .ant-modal-header,
.app-modal .ant-modal-footer {
    flex: none;
}

.app-modal .ant-modal-body {
    min-height: 0;
    padding: 6px 2px;
    overflow: auto;
    overflow-wrap: anywhere;
}

.app-modal-full .ant-modal {
    top: 0;
    max-width: none;
    margin: 0;
}

.app-modal-full .ant-modal-content {
    height: 100dvh;
    max-height: none;
    border-radius: 0;
}

@media (max-width: 768px) {
    .app-modal .ant-modal-content {
        padding: 16px;
    }

    .app-modal:is(.app-modal-medium, .app-modal-large, .app-modal-wide)
        .ant-modal {
        top: 0;
        width: 100vw !important;
        max-width: none;
        margin: 0;
    }

    .app-modal:is(.app-modal-medium, .app-modal-large, .app-modal-wide)
        .ant-modal-content {
        height: 100dvh;
        max-height: none;
        border-radius: 0;
    }
}
</style>
