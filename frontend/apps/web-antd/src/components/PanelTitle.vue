<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';

import { $t } from '@vben/locales';

import { Tooltip } from 'ant-design-vue';
const props = defineProps<{
    busy?: boolean;
    expandable?: boolean;
    full?: boolean;
}>();
defineEmits<{ close: []; toggle: [] }>();
const mobile = window.matchMedia('(max-width: 768px)');
const compact = ref(mobile.matches);
const expandButton = ref<HTMLButtonElement>();
const closeButton = ref<HTMLButtonElement>();

function syncControls() {
    if (mobile.matches && document.activeElement === expandButton.value) {
        closeButton.value?.focus({ preventScroll: true });
    }
    compact.value = mobile.matches;
}
mobile.addEventListener('change', syncControls);
onBeforeUnmount(() => mobile.removeEventListener('change', syncControls));

const label = computed(() =>
    $t(props.full ? 'business.stats_restore' : 'business.stats_full'),
);
</script>
<template>
    <span class="panel-title">
        <span v-if="$slots.default" class="caption"><slot></slot></span>
        <span class="controls">
            <Tooltip
                v-if="expandable && !compact"
                :title="label"
                placement="bottom"
            >
                <button
                    type="button"
                    ref="expandButton"
                    class="expand"
                    :disabled="busy"
                    :aria-label="label"
                    @click="$emit('toggle')"
                >
                    <svg aria-hidden="true" viewBox="0 0 24 24">
                        <path
                            :d="
                                full
                                    ? 'M9 3v6H3m12-6v6h6M3 15h6v6m6 0v-6h6'
                                    : 'M9 3H3v6m12-6h6v6M3 15v6h6m6 0h6v-6'
                            "
                        />
                    </svg>
                </button>
            </Tooltip>
            <Tooltip :title="$t('business.panelClose')" placement="bottom">
                <button
                    type="button"
                    ref="closeButton"
                    class="dismiss"
                    :disabled="busy"
                    :aria-label="$t('business.panelClose')"
                    @click="$emit('close')"
                >
                    <svg aria-hidden="true" viewBox="0 0 24 24">
                        <path d="M4 4l16 16M20 4L4 20" />
                    </svg>
                </button>
            </Tooltip>
        </span>
    </span>
</template>
<style scoped>
.panel-title,
.controls {
    display: flex;
    align-items: center;
}

.panel-title {
    gap: 12px;
    justify-content: space-between;
}

.caption {
    min-width: 0;
    overflow-wrap: anywhere;
}

.controls {
    flex: none;
    gap: 4px;
}

.controls button {
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    padding: 0;
    color: hsl(var(--muted-foreground));
    cursor: pointer;
    background: transparent;
    border: 0;
    border-radius: 6px;
    transition:
        background-color 0.15s,
        color 0.15s;
}

.controls svg {
    display: block;
    width: 16px;
    height: 16px;
    fill: none;
    stroke: currentcolor;
    stroke-width: 2;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.controls button:focus-visible {
    outline: 2px solid hsl(var(--primary));
    outline-offset: 1px;
}

.controls button:disabled {
    cursor: not-allowed;
    opacity: 0.45;
}

@media (hover: hover) {
    .controls button:enabled:hover {
        color: hsl(var(--foreground));
        background: hsl(var(--muted));
    }

    .controls .dismiss:enabled:hover {
        color: #ef4444;
        background: rgb(239 68 68 / 12%);
    }
}
</style>
