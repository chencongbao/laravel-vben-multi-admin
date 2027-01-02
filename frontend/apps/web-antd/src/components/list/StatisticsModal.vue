<script setup lang="ts">
import type { Source } from './statistics';

import { ref } from 'vue';

import { $t } from '@vben/locales';

import AppModal from '../AppModal.vue';
import ListStatistics from './ListStatistics.vue';
defineProps<{ pageKey: string; source: Source; title: string }>();
defineEmits<{ close: [] }>();
const editing = ref(false);
</script>
<template>
    <AppModal
        open
        size="wide"
        fullscreen
        :footer="false"
        :loading="editing"
        :z-index="850"
        @close="$emit('close')"
    >
        <template #title>
            {{ title }} · {{ $t('business.stats_detail') }}
        </template>
        <ListStatistics
            :page-key="pageKey"
            :source="source"
            detail
            @editing="editing = $event"
        />
    </AppModal>
</template>
