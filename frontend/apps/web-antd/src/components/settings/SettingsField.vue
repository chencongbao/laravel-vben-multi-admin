<script setup lang="ts">
import { useId } from 'vue';
defineProps<{
    compact?: boolean;
    grouped?: boolean;
    hint: string;
    label: string;
    required?: boolean;
}>();
const id = useId();
</script>
<template>
    <div class="setting-field" :class="{ 'is-compact': compact }">
        <div class="setting-grid">
            <component
                :is="grouped ? 'div' : 'label'"
                class="setting-line"
                :role="grouped ? 'group' : undefined"
                :aria-labelledby="grouped ? id : undefined"
                :aria-describedby="`${id}-help`"
            >
                <span class="setting-label" :id="id">
                    <span
                        v-if="required"
                        aria-hidden="true"
                        class="text-destructive"
                    >
                        *
                    </span>
                    {{ label }}
                </span>
                <span class="setting-control"><slot></slot></span>
            </component>
            <span class="setting-help" :id="`${id}-help`">
                <svg
                    aria-hidden="true"
                    viewBox="0 0 20 20"
                    width="16"
                    height="16"
                    fill="currentColor"
                >
                    <path
                        fill-rule="evenodd"
                        d="M10 19a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM9 9h2v6H9zm0-4h2v2H9z"
                    />
                </svg>
                {{ hint }}
            </span>
        </div>
    </div>
</template>
<style scoped>
.setting-field {
    min-width: 0;
    container-type: inline-size;
}

.setting-line,
.setting-help {
    min-width: 0;
    overflow-wrap: anywhere;
}

.setting-line {
    display: grid;
    gap: 8px;
    align-items: center;
    font-size: 14px;
}

.setting-control {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    min-width: 0;
    min-height: 38px;
}

.setting-control :deep(.ant-select),
.setting-control :deep(.ant-input-affix-wrapper),
.setting-control :deep(input.ant-input:not(.ant-input-affix-wrapper input)) {
    width: 100%;
    min-height: 38px;
}

.setting-control :deep(.ant-select-single .ant-select-selector) {
    align-items: center;
    min-height: 38px;
}

.setting-help {
    display: flex;
    gap: 7px;
    align-items: flex-start;
    margin-top: 6px;
    font-size: 13px;
    line-height: 20px;
    color: hsl(var(--muted-foreground));
}

.setting-help svg {
    flex: none;
    margin-top: 2px;
    opacity: 0.8;
}

@container (min-width: 760px) {
    .setting-grid {
        display: grid;
        grid-template-columns: 160px minmax(0, min(42%, 680px)) minmax(0, 1fr);
        gap: 16px;
        align-items: center;
    }

    .is-compact .setting-grid {
        grid-template-columns: 160px max-content minmax(0, 1fr);
    }

    .setting-line {
        display: contents;
    }

    .setting-label {
        text-align: right;
    }

    .setting-help {
        margin: 0;
    }
}
</style>
