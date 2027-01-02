<script setup lang="ts">
import { $t } from '@vben/locales';

import { Button } from 'ant-design-vue';

import SettingsActions from './SettingsActions.vue';

defineProps<{ busy: boolean; dirty: boolean }>();
defineEmits<{ reset: [] }>();
</script>
<template>
    <SettingsActions>
        <Button type="primary" html-type="submit" :disabled="busy || !dirty">
            {{ $t('business.save') }}
        </Button>
        <Button
            html-type="button"
            :disabled="busy || !dirty"
            @click="$emit('reset')"
        >
            {{ $t('business.reset') }}
        </Button>
    </SettingsActions>
</template>
