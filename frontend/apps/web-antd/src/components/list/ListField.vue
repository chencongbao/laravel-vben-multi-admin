<script setup lang="ts">
defineProps<{ label: string }>();
</script>
<template>
    <div class="field" role="group" :aria-label="label">
        <span class="field-label" :title="label">{{ label }}</span>
        <slot></slot>
    </div>
</template>
<style scoped>
.field {
    display: flex;
    align-items: stretch;
    width: 100%;
    min-width: 0;
}

.field-label {
    box-sizing: border-box;
    flex: 0 0 100px;
    min-width: 0;
    padding: 0 5px;
    overflow: hidden;
    text-overflow: ellipsis;
    font-size: 13px;
    font-weight: 500;
    line-height: calc(var(--list-height, 38px) - 2px);
    text-align: center;
    white-space: nowrap;
    background: hsl(var(--muted) / 46%);
    border: 1px solid hsl(var(--border));
    border-right: 0;
    border-radius: var(--list-radius, 6px) 0 0 var(--list-radius, 6px);
}

.field > :deep(.ant-select),
.field > :deep(.ant-input),
.field > :deep(.ant-input-affix-wrapper) {
    flex: 1;
    width: 0;
    min-width: 0;
}

.field :deep(.ant-select-selector),
.field > :deep(.ant-input),
.field > :deep(.ant-input-affix-wrapper) {
    border-radius: 0 var(--list-radius, 6px) var(--list-radius, 6px) 0 !important;
}
</style>
