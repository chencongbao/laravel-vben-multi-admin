<script setup lang="ts">
import { InputNumber } from 'ant-design-vue';
const props = defineProps<{
    disabled?: boolean;
    label: string;
    max: number;
    min: number;
}>();
const value = defineModel<number>('value', { default: undefined });
function step(by: number) {
    value.value = Math.min(
        props.max,
        Math.max(props.min, (value.value ?? props.min) + by),
    );
}
</script>
<template>
    <span class="steps">
        <button
            type="button"
            :disabled="disabled || (value ?? min) <= min"
            :aria-label="`${label} −1`"
            @click="step(-1)"
        >
            −
        </button>
        <InputNumber
            v-model:value="value"
            :aria-label="label"
            :disabled="disabled"
            :min="min"
            :max="max"
            :precision="0"
            :controls="false"
        />
        <button
            type="button"
            :disabled="disabled || (value ?? min) >= max"
            :aria-label="`${label} +1`"
            @click="step(1)"
        >
            +
        </button>
    </span>
</template>
<style scoped>
.steps {
    display: grid;
    grid-template-columns: 36px minmax(0, 1fr) 36px;
    width: 160px;
    max-width: 100%;
}

.steps button {
    font-size: 18px;
    background: hsl(var(--muted));
    border: 1px solid hsl(var(--border));
    border-radius: 6px 0 0 6px;
}

.steps button:last-child {
    border-radius: 0 6px 6px 0;
}

.steps button:disabled {
    opacity: 0.45;
}

.steps button:hover:enabled {
    color: hsl(var(--primary));
}

.steps :deep(.ant-input-number) {
    width: 100%;
    border-radius: 0;
}

.steps :deep(input) {
    height: 36px;
    padding: 0 4px;
    text-align: center;
}
</style>
