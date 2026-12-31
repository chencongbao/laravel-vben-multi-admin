<script setup lang="ts">
import { computed, ref, watch, onBeforeUnmount, onMounted, onActivated, onDeactivated } from "vue";
import { Select, Switch } from "ant-design-vue";
import { $t } from "@vben/locales";
const props = defineProps<{ paused: boolean; failed: boolean; refresh: () => Promise<void> }>();
const enabled = ref(false),
    visible = ref(!document.hidden),
    active = ref(true),
    seconds = ref(10),
    left = ref(10);
let timer: ReturnType<typeof setTimeout> | undefined,
    failures = 0,
    generation = 0;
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
onMounted(() => document.addEventListener("visibilitychange", visibility));
onBeforeUnmount(() => {
    generation++;
    clearTimeout(timer);
    document.removeEventListener("visibilitychange", visibility);
});
</script>
<template>
    <div class="auto">
        <span v-if="enabled" class="count">{{
            paused ? $t("business.listPaused") : $t("business.nextRefresh", { n: left })
        }}</span>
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
                <path d="M12 6v6l4 2" /></svg
            >{{ $t("business.autoRefresh")
            }}<Switch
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
    align-items: center;
    gap: 7px;
    flex-wrap: wrap;
}
.auto {
    gap: var(--list-gap, 12px);
}
.switcher {
    flex-wrap: nowrap;
    padding: 0 var(--list-padding, 18px);
    height: var(--list-height, 38px);
    border-radius: var(--list-radius, 6px);
    background: hsl(var(--card));
    border: 1px solid color-mix(in srgb, hsl(var(--primary)) 55%, hsl(var(--border)));
    color: hsl(var(--primary));
    font-size: 14px;
}
.count {
    color: hsl(var(--muted-foreground));
    font-size: 12px;
    font-variant-numeric: tabular-nums;
}
</style>
