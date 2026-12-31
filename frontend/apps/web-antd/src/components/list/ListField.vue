<script setup lang="ts">
defineProps<{ label: string; wide?: boolean }>();
</script>
<template>
    <div class="field" :class="{ wide }" role="group" :aria-label="label">
        <span>{{ label }}</span
        ><slot />
    </div>
</template>
<style scoped>
.field {
    display: flex;
    align-items: stretch;
    min-width: 0;
    width: 260px;
    max-width: 100%;
}
.field.wide {
    width: 330px;
}
.field > span {
    border: 1px solid hsl(var(--border));
    border-right: 0;
    background: hsl(var(--muted) / 0.46);
    line-height: 30px;
    padding: 0 13px;
    text-align: center;
    white-space: nowrap;
    min-width: 74px;
    font-size: 13px;
    font-weight: 500;
    border-radius: 4px 0 0 4px;
}
.field > :deep(.ant-select),
.field > :deep(.ant-input),
.field > :deep(.ant-input-affix-wrapper) {
    min-width: 0;
    flex: 1;
    width: 0;
}
.field :deep(.ant-select-selector),
.field > :deep(.ant-input),
.field > :deep(.ant-input-affix-wrapper) {
    border-radius: 0 4px 4px 0 !important;
}
@media (max-width: 620px) {
    .field,
    .field.wide {
        width: 100%;
    }
}
</style>
