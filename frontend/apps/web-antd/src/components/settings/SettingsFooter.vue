<script setup lang="ts">
import { Button } from 'ant-design-vue';

import SettingsActions from './SettingsActions.vue';
defineProps<{ busy: boolean; disabled?: boolean; submit?: boolean }>();
defineEmits<{ save: [] }>();
</script>
<template>
    <SettingsActions>
        <Button
            type="primary"
            :html-type="submit ? 'submit' : 'button'"
            :loading="busy"
            :disabled="disabled || busy"
            @click="$emit('save')"
        >
            <template #icon>
                <svg
                    class="mr-1 inline-block"
                    width="16"
                    height="16"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M4 3h12l5 5v13H3V3zM8 3v6h8V3M7 21v-8h10v8" />
                </svg>
            </template>
            <slot></slot>
        </Button>
    </SettingsActions>
</template>
