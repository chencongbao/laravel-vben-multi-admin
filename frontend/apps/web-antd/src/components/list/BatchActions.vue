<script setup lang="ts">
import { ref, watch } from 'vue';

import { $t } from '@vben/locales';

import { Button, Dropdown, Input, Menu, MenuItem, Modal } from 'ant-design-vue';

import PanelTitle from '../PanelTitle.vue';
export type BatchAction = {
    danger?: boolean;
    disabled?: boolean;
    key: string;
    label: string;
};
type Key = number | string;
const props = defineProps<{
    actions: BatchAction[];
    available: Key[];
    disabled?: boolean;
}>();
const emit = defineEmits<{ run: [key: string, ids: Key[], reason: string] }>();
const selected = defineModel<Key[]>('selectedKeys', { required: true });
const pending = ref<BatchAction>();
const reason = ref('');
watch(
    [selected, () => props.disabled, () => props.available],
    () => (pending.value = undefined),
);
function confirm() {
    const action = pending.value;
    if (
        !action ||
        props.disabled ||
        !props.actions.some((a) => a.key === action.key && !a.disabled) ||
        selected.value.length === 0 ||
        selected.value.some((id) => !props.available.includes(id)) ||
        !reason.value.trim()
    )
        return;
    pending.value = undefined;
    emit('run', action.key, [...selected.value], reason.value.trim());
}
</script>
<template>
    <Dropdown
        :trigger="['click']"
        :disabled="disabled || selected.length === 0"
    >
        <Button :disabled="disabled || selected.length === 0">
            {{ $t('business.bulk') }}
            <span aria-hidden="true">▾</span>
        </Button>
        <template #overlay>
            <Menu>
                <MenuItem
                    v-for="a in actions"
                    :key="a.key"
                    :danger="a.danger"
                    :disabled="a.disabled"
                    @click="
                        reason = '';
                        pending = a;
                    "
                >
                    {{ a.label }}
                </MenuItem>
            </Menu>
        </template>
    </Dropdown>
    <template v-if="selected.length > 0">
        <span aria-live="polite" style="white-space: nowrap">
            {{ $t('business.selectedCount', { n: selected.length }) }}
        </span>
        <Button
            :disabled="disabled"
            @click="selected = available.filter((id) => !selected.includes(id))"
        >
            {{ $t('business.invert') }}
        </Button>
        <Button :disabled="disabled" @click="selected = []">
            {{ $t('business.clearSelection') }}
        </Button>
    </template>
    <Modal
        :closable="false"
        :open="!!pending"
        :ok-text="pending?.label"
        :cancel-text="$t('business.cancel')"
        :ok-button-props="{
            danger: pending?.danger,
            disabled: !reason.trim() || disabled,
        }"
        @cancel="pending = undefined"
        @ok="confirm"
    >
        <template #title>
            <PanelTitle @close="pending = undefined">
                {{
                    $t('business.confirmBulk', {
                        action: pending?.label,
                        n: selected.length,
                    })
                }}
            </PanelTitle>
        </template>
        <p style="max-height: 25vh; overflow: auto; overflow-wrap: anywhere">
            {{ $t('business.recordId') }} · {{ selected.join(', ') }}
        </p>
        <Input
            v-model:value="reason"
            :maxlength="64"
            :placeholder="$t('business.reasonForChange')"
            :aria-label="$t('business.reasonForChange')"
        />
    </Modal>
</template>
