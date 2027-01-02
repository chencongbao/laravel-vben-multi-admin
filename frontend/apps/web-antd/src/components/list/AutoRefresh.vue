<script setup lang="ts">
import {
    computed,
    onActivated,
    onBeforeUnmount,
    onDeactivated,
    onMounted,
    ref,
    watch,
} from 'vue';

import { $t } from '@vben/locales';

import { Select, Switch } from 'ant-design-vue';
const props = defineProps<{
    failed: boolean;
    paused: boolean;
    refresh: () => Promise<void>;
}>();
const active = ref(true);
const enabled = ref(false);
const left = ref(10);
const seconds = ref(10);
const visible = ref(!document.hidden);
let failures = 0;
let generation = 0;
let timer: ReturnType<typeof setTimeout> | undefined;
const paused = computed(() => props.paused || !visible.value || !active.value);
function visibility() {
    visible.value = !document.hidden;
}
function schedule() {
    clearTimeout(timer);
    const current = ++generation;
    if (!enabled.value || paused.value) return;
    left.value = Math.min(120, seconds.value * 2 ** failures);
    async function tick() {
        if (current !== generation || paused.value || !enabled.value) return;
        if (--left.value > 0) {
            timer = setTimeout(tick, 1000);
            return;
        }
        await props.refresh();
        if (current === generation) schedule();
    }
    timer = setTimeout(tick, 1000);
}
watch([enabled, seconds], () => {
    failures = 0;
    schedule();
});
watch(paused, (p) => {
    if (!p) failures = props.failed ? Math.min(5, failures + 1) : 0;
    schedule();
});
onActivated(() => (active.value = true));
onDeactivated(() => (active.value = false));
onMounted(() => document.addEventListener('visibilitychange', visibility));
onBeforeUnmount(() => {
    generation++;
    clearTimeout(timer);
    document.removeEventListener('visibilitychange', visibility);
});
</script>
<template>
    <div class="auto">
        <span v-if="enabled" class="count">
            {{
                paused
                    ? $t('business.listPaused')
                    : $t('business.nextRefresh', { n: left })
            }}
        </span>
        <div class="switcher">
            <svg
                width="15"
                height="15"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
            >
                <circle cx="12" cy="12" r="9" />
                <path d="M12 6v6l4 2" />
            </svg>
            {{ $t('business.autoRefresh') }}
            <Switch
                v-model:checked="enabled"
                size="small"
                :aria-label="$t('business.autoRefresh')"
            />
        </div>
        <Select
            v-if="enabled"
            v-model:value="seconds"
            :aria-label="$t('business.interval')"
            style="min-width: 86px"
            :options="
                [5, 10, 30, 60].map((value) => ({
                    value,
                    label: $t('business.listSeconds', { n: value }),
                }))
            "
        />
    </div>
</template>
<style scoped>
.auto,
.switcher {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    align-items: center;
}

.auto {
    gap: var(--list-gap, 12px);
}

.switcher {
    flex-wrap: nowrap;
    height: var(--list-height, 38px);
    padding: 0 var(--list-padding, 18px);
    font-size: 14px;
    color: hsl(var(--primary));
    background: hsl(var(--card));
    border: 1px solid
        color-mix(in srgb, hsl(var(--primary)) 55%, hsl(var(--border)));
    border-radius: var(--list-radius, 6px);
}

.count {
    font-size: 12px;
    font-variant-numeric: tabular-nums;
    color: hsl(var(--muted-foreground));
}
</style>
