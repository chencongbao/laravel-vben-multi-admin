<script setup lang="ts">
import type { Source } from './statistics';
import type { useStatisticsLayout } from './useStatisticsLayout';

import { ArrowDown, ArrowUp, GripVertical } from '@vben/icons';
import { $t } from '@vben/locales';

import { Alert, Button, Checkbox, Select } from 'ant-design-vue';

import AppModal from '../AppModal.vue';
const props = defineProps<{
    detail: boolean;
    layout: ReturnType<typeof useStatisticsLayout>;
    source: Source;
}>();
const {
    charts,
    cols,
    count,
    density,
    draft,
    drag,
    move,
    open,
    options,
    reset,
    save,
    saving,
    settingsError,
} = props.layout;
const t = (key: string) => $t('business.stats_' + key);
</script>
<template>
    <AppModal
        :footer="false"
        size="default"
        fullscreen
        :open="open"
        :loading="saving"
        :title="t(detail ? 'detailSettings' : 'summarySettings')"
        @close="open = false"
    >
        <div class="prefs">
            <Alert v-if="settingsError" :message="settingsError" type="error" />
            <label v-if="detail">
                {{ t('perRow') }}
                <Select
                    style="width: 130px"
                    v-model:value="count"
                    :options="
                        cols.map((value, i) => ({
                            value,
                            label: i ? String(i + 1) : t('auto'),
                        }))
                    "
                />
            </label>
            <Checkbox v-if="detail" v-model:checked="density">
                {{ t('compact') }}
            </Checkbox>
            <strong>{{ t('cards') }}</strong>
            <div
                class="choice"
                v-for="(item, i) in draft"
                :key="item.field"
                draggable="true"
                @dragstart="drag = i"
                @dragend="drag = -1"
                @dragover.prevent
                @drop.prevent="move(drag, i)"
            >
                <GripVertical :size="16" />
                <Checkbox v-model:checked="item.visible">
                    {{ t(item.field) }}
                </Checkbox>
                <Button
                    :aria-label="t('up')"
                    :disabled="!i"
                    @click="move(i, i - 1)"
                >
                    <ArrowUp :size="14" />
                </Button>
                <Button
                    :aria-label="t('down')"
                    :disabled="i === draft.length - 1"
                    @click="move(i, i + 1)"
                >
                    <ArrowDown :size="14" />
                </Button>
            </div>
            <template v-if="detail">
                <strong>{{ t('detail') }}</strong>
                <Checkbox.Group
                    v-model:value="charts"
                    :options="
                        options
                            .filter(
                                (k) =>
                                    k === 'distribution' ||
                                    (source.kind === 'roles'
                                        ? k === 'breakdown'
                                        : source.kind === 'users'
                                          ? k === 'trend'
                                          : true),
                            )
                            .map((value) => ({ value, label: t(value) }))
                    "
                />
            </template>
            <div class="choice">
                <Button @click="reset">{{ t('defaults') }}</Button>
                <Button
                    type="primary"
                    :loading="saving"
                    :disabled="!draft.some((x) => x.visible)"
                    @click="save"
                >
                    {{ t('save') }}
                </Button>
            </div>
        </div>
    </AppModal>
</template>
<style scoped>
.prefs {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
    min-width: 0;
    container-type: inline-size;
}

.choice {
    display: flex;
    gap: 8px;
    align-items: center;
}

.choice :deep(.ant-checkbox-wrapper) {
    flex: 1;
}
</style>
