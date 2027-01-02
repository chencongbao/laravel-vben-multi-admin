<script setup lang="ts">
import { computed, inject, onBeforeUnmount, ref, watch } from 'vue';

import { ArrowDown, ArrowUp, GripVertical, Settings } from '@vben/icons';
import { $t } from '@vben/locales';

import { Alert, Button, Checkbox, InputNumber, message } from 'ant-design-vue';

import { api } from '../../session';
import AppModal from '../AppModal.vue';
import {
    type Choice,
    columnHost,
    fieldOf,
    type GridColumn,
    type Layout,
    mergeLayout,
} from './columns';

const props = defineProps<{ columns: GridColumn[]; pageKey: string }>();
const emit = defineEmits<{ change: [value: Choice[]] }>();
const host = inject(columnHost, null);
const error = ref('');
const open = ref(false);
const ready = ref(false);
const saving = ref(false);
const draft = ref<Choice[]>([]);
const drag = ref(-1);
const hover = ref(-1);
const layout = ref<Layout>({ revision: 0, columns: [] });
const byKey = computed(
    () => new Map(props.columns.map((c) => [fieldOf(c), c])),
);
const invalid = computed(
    () =>
        !draft.value.some((i) => i.visible) ||
        draft.value.some(
            (i) =>
                i.width !== undefined &&
                (!Number.isInteger(i.width) || i.width < 80 || i.width > 800),
        ),
);
let epoch = 0;
function pause() {
    if (host) host.paused.value = open.value || saving.value;
}
watch([open, saving], pause);
onBeforeUnmount(() => {
    epoch++;
    if (host) host.paused.value = false;
});
const reason = (e: unknown) =>
    e instanceof Error ? e.message : $t('business.actionFailed');
async function read() {
    const current = ++epoch;
    ready.value = false;
    error.value = '';
    saving.value = false;
    open.value = false;
    layout.value = { revision: 0, columns: [] };
    emit('change', []);
    try {
        const result = await api<Layout>(
            'preferences/columns?page_key=' + encodeURIComponent(props.pageKey),
        );
        if (current !== epoch) return;
        layout.value = result;
        ready.value = true;
        emit('change', result.columns);
    } catch (error_) {
        if (current === epoch) error.value = reason(error_);
    }
}
watch(() => props.pageKey, read, { immediate: true });
function show() {
    if (!ready.value) {
        void read();
        return;
    }
    draft.value = mergeLayout(props.columns, layout.value.columns);
    error.value = '';
    open.value = true;
}
function move(from: number, to: number) {
    if (
        from >= 0 &&
        to >= 0 &&
        from < draft.value.length &&
        to < draft.value.length &&
        from !== to
    ) {
        const [item] = draft.value.splice(from, 1);
        draft.value.splice(to, 0, item!);
    }
    drag.value = hover.value = -1;
}
async function persist(columns: Choice[]) {
    if (!ready.value || saving.value) return;
    const current = epoch;
    saving.value = true;
    error.value = '';
    try {
        const result = await api<Layout>('preferences/columns/save', {
            page_key: props.pageKey,
            revision: layout.value.revision,
            columns,
        });
        if (current !== epoch) return;
        layout.value = result;
        emit('change', result.columns);
        open.value = false;
        message.success($t('business.saved'), 1);
    } catch (error_) {
        if (current !== epoch) return;
        error.value = reason(error_);
        if (!open.value) message.error(error.value);
        if ((error_ as { status?: number }).status === 409) {
            message.warning($t('business.conflict'));
            void read();
        } else emit('change', [...layout.value.columns]);
    } finally {
        if (current === epoch) saving.value = false;
    }
}
function resize(field: string, width: number) {
    if (!ready.value || saving.value || open.value || !Number.isFinite(width))
        return;
    const values = mergeLayout(props.columns, layout.value.columns);
    const item = values.find((v) => v.field === field);
    if (!item) return;
    item.width = Math.max(80, Math.min(800, Math.round(width)));
    void persist(values);
}
defineExpose({ resize });
</script>
<template>
    <Teleport v-if="host?.target.value" :to="host.target.value">
        <Button
            :loading="saving || (!ready && !error)"
            :title="error || $t('business.columns')"
            @click="show"
        >
            <Settings :size="16" />
            {{
                !ready && error
                    ? $t('business.retryColumns')
                    : $t('business.columns')
            }}
        </Button>
    </Teleport>
    <AppModal
        :footer="false"
        size="default"
        fullscreen
        :loading="saving"
        :open="open"
        :title="$t('business.columns')"
        @close="open = false"
    >
        <p class="guide">{{ $t('business.columnHelp') }}</p>
        <div class="prefs">
            <div class="line head">
                <span>{{ $t('business.columnName') }}</span>
                <span>{{ $t('business.columnWidth') }}</span>
            </div>
            <div
                v-for="(item, i) in draft"
                :key="item.field"
                class="line"
                :class="{ over: hover === i && drag !== i }"
                @dragover.prevent="hover = i"
                @drop.prevent="move(drag, i)"
            >
                <span
                    class="handle"
                    draggable="true"
                    :title="$t('business.dragColumn')"
                    @dragstart="
                        drag = i;
                        $event.dataTransfer?.setData('text/plain', item.field);
                    "
                    @dragend="drag = hover = -1"
                >
                    <GripVertical :size="17" />
                </span>
                <Checkbox v-model:checked="item.visible">
                    {{ byKey.get(item.field)?.title }}
                </Checkbox>
                <InputNumber
                    :value="item.width"
                    :aria-label="byKey.get(item.field)?.title"
                    :min="80"
                    :max="800"
                    :precision="0"
                    :placeholder="$t('business.autoWidth')"
                    @update:value="
                        (v) =>
                            (item.width = typeof v === 'number' ? v : undefined)
                    "
                />
                <Button
                    type="text"
                    size="small"
                    :disabled="!i"
                    :aria-label="$t('business.moveUp')"
                    @click="move(i, i - 1)"
                >
                    <ArrowUp :size="14" />
                </Button>
                <Button
                    type="text"
                    size="small"
                    :disabled="i === draft.length - 1"
                    :aria-label="$t('business.moveDown')"
                    @click="move(i, i + 1)"
                >
                    <ArrowDown :size="14" />
                </Button>
            </div>
        </div>
        <Alert
            v-if="invalid || error"
            type="warning"
            :message="error || $t('business.keepColumn')"
        />
        <div class="buttons">
            <Button
                :disabled="saving"
                @click="draft = mergeLayout(columns, [])"
            >
                {{ $t('business.restoreColumns') }}
            </Button>
            <Button :disabled="saving" @click="open = false">
                {{ $t('business.cancel') }}
            </Button>
            <Button
                type="primary"
                :disabled="invalid"
                :loading="saving"
                @click="persist(draft)"
            >
                {{ $t('business.save') }}
            </Button>
        </div>
    </AppModal>
</template>
<style scoped>
.guide {
    margin: 0 0 16px;
    font-size: 13px;
    line-height: 1.65;
    color: hsl(var(--muted-foreground));
}

.prefs {
    margin-bottom: 16px;
    overflow: hidden;
    border: 1px solid hsl(var(--border));
    border-radius: 6px;
}

.line {
    display: grid;
    grid-template-columns: 22px 1fr 84px 24px 24px;
    gap: 5px;
    align-items: center;
    padding: 10px 8px;
    border-bottom: 1px solid hsl(var(--border));
}

.line:last-child {
    border-bottom: none;
}

.line .ant-input-number {
    width: 100%;
}

.line.head {
    font-size: 13px;
    font-weight: 600;
    background: hsl(var(--muted) / 60%);
}

.head span:first-child {
    grid-column: 1/3;
    padding-left: 8px;
}

.head span:last-child {
    grid-column: 3/6;
}

.handle {
    padding: 6px 0;
    color: hsl(var(--muted-foreground));
    cursor: grab;
}

.handle svg {
    pointer-events: none;
}

.over {
    background: hsl(var(--primary) / 10%);
    box-shadow: inset 0 -2px hsl(var(--primary));
}

.buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.buttons button:first-child {
    margin-right: auto;
}
</style>
