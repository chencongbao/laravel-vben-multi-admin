<script lang="ts">
export type TableAction = {
    danger?: boolean;
    disabled?: boolean;
    key: string;
    label: string;
    onClick: () => void;
    short?: string;
};
</script>
<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { $t } from '@vben/locales';

import { Dropdown, Menu, MenuItem } from 'ant-design-vue';

const props = defineProps<{ actions: TableAction[]; disabled?: boolean }>();
const host = ref<HTMLElement>();
const ruler = ref<HTMLElement>();
const count = ref(0);
const expanded = ref(false);
const inline = computed(() => props.actions.slice(0, count.value));
const extra = computed(() => props.actions.slice(count.value));
const more = computed(() => $t('business.actionMore'));
let observer: ResizeObserver;

// Measure the same labels and padding as the real buttons, including the menu trigger.
function measure() {
    if (!host.value || !ruler.value) return;
    const available = host.value.clientWidth;
    const buttons = Array.from(
        ruler.value.children,
        (el) => el.getBoundingClientRect().width,
    );
    const trigger = buttons.pop() ?? 0;
    const gap = Number.parseFloat(getComputedStyle(ruler.value).columnGap);
    let n = Math.min(2, props.actions.length);
    while (n > 0) {
        const widths = buttons.slice(0, n);
        if (n < props.actions.length) widths.push(trigger);
        if (
            widths.reduce((a, b) => a + b, 0) + gap * (widths.length - 1) <=
            available
        )
            break;
        n--;
    }
    if (count.value !== n) expanded.value = false;
    count.value = n;
}
onMounted(() => {
    observer = new ResizeObserver(measure);
    observer.observe(host.value!);
    observer.observe(ruler.value!);
    measure();
});
onBeforeUnmount(() => observer?.disconnect());
watch(
    () => [more.value, ...props.actions.map((a) => a.short ?? a.label)],
    measure,
    {
        flush: 'post',
    },
);
function run(action: TableAction) {
    expanded.value = false;
    if (!props.disabled && !action.disabled) action.onClick();
}
</script>
<template>
    <div ref="host" class="row-actions" @click.stop>
        <div ref="ruler" aria-hidden="true" class="ruler">
            <span
                v-for="a in actions.slice(0, 2)"
                :key="a.key"
                class="action-btn"
            >
                {{ a.short ?? a.label }}
            </span>
            <span class="action-btn more">{{ more }}</span>
        </div>
        <button
            v-for="a in inline"
            :key="a.key"
            type="button"
            class="action-btn"
            :class="{ danger: a.danger }"
            :disabled="disabled || a.disabled"
            :title="a.label"
            :aria-label="a.label"
            @click="run(a)"
        >
            {{ a.short ?? a.label }}
        </button>
        <Dropdown
            v-if="extra.length > 0"
            v-model:open="expanded"
            :trigger="['click']"
            placement="bottomRight"
            :disabled="disabled"
        >
            <button
                type="button"
                class="action-btn more"
                :disabled="disabled"
                aria-haspopup="menu"
                :aria-expanded="expanded"
            >
                {{ more }}
            </button>
            <template #overlay>
                <Menu :selectable="false">
                    <MenuItem
                        v-for="a in extra"
                        :key="a.key"
                        :danger="a.danger"
                        :disabled="disabled || a.disabled"
                        @click="run(a)"
                    >
                        {{ a.label }}
                    </MenuItem>
                </Menu>
            </template>
        </Dropdown>
        <slot v-if="actions.length === 0"></slot>
    </div>
</template>
<style scoped>
.row-actions,
.ruler {
    display: flex;
    gap: 6px;
    align-items: center;
    justify-content: center;
    white-space: nowrap;
}

.row-actions {
    position: relative;
    width: 100%;
    overflow: hidden;
}

.ruler {
    position: absolute;
    left: 0;
    visibility: hidden;
    width: max-content;
    pointer-events: none;
}

.action-btn {
    --ink: hsl(var(--primary));

    box-sizing: border-box;
    display: inline-flex;
    flex: none;
    align-items: center;
    justify-content: center;
    height: 30px;
    padding: 0 9px;
    font: inherit;
    font-size: 13px;
    line-height: 1;
    color: var(--ink);
    cursor: pointer;
    background: hsl(var(--background));
    border: 1px solid color-mix(in srgb, var(--ink) 32%, hsl(var(--border)));
    border-radius: 4px;
    transition:
        background-color 0.15s,
        color 0.15s;
}

.more {
    --ink: hsl(var(--muted-foreground));
}

.more::after {
    width: 6px;
    height: 6px;
    margin: -3px 1px 0 7px;
    content: '';
    border: solid currentcolor;
    border-width: 0 1.5px 1.5px 0;
    transform: rotate(45deg);
}

.danger {
    --ink: hsl(var(--destructive));
}

.action-btn:enabled:hover,
.action-btn[aria-expanded='true'] {
    color: white;
    background: var(--ink);
    border-color: var(--ink);
}

.action-btn:focus-visible {
    outline: 2px solid var(--ink);
    outline-offset: -3px;
}

.action-btn:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}
</style>
