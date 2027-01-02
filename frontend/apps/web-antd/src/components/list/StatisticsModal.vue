<script setup lang="ts">
import type { Source } from './statistics';

import { ref } from 'vue';

import { $t } from '@vben/locales';

import { Modal } from 'ant-design-vue';

import PanelTitle from '../PanelTitle.vue';
import ListStatistics from './ListStatistics.vue';
defineProps<{ pageKey: string; source: Source; title: string }>();
defineEmits<{ close: [] }>();
const editing = ref(false);
const full = ref(false);
</script>
<template>
    <Modal
        :closable="false"
        open
        :width="full ? '100vw' : '85vw'"
        :footer="null"
        :keyboard="!editing"
        :mask-closable="!editing"
        :z-index="850"
        :wrap-class-name="full ? 'list-analysis expanded' : 'list-analysis'"
        @cancel="!editing && $emit('close')"
    >
        <template #title>
            <PanelTitle
                expandable
                :full="full"
                :busy="editing"
                @toggle="full = !full"
                @close="$emit('close')"
            >
                {{ title }} · {{ $t('business.stats_detail') }}
            </PanelTitle>
        </template>
        <ListStatistics
            :page-key="pageKey"
            :source="source"
            detail
            @editing="editing = $event"
        />
    </Modal>
</template>
<style>
.list-analysis .ant-modal {
    top: 6vh;
    padding: 0;
}

.list-analysis .ant-modal-body {
    max-height: calc(88dvh - 96px);
    padding: 6px 2px;
    overflow: auto;
}

.list-analysis.expanded .ant-modal {
    top: 0;
    max-width: none;
    margin: 0;
}

.list-analysis.expanded .ant-modal-content {
    height: 100dvh;
    border-radius: 0;
}

.list-analysis.expanded .ant-modal-body {
    max-height: calc(100dvh - 90px);
}

@media (max-width: 768px) {
    .list-analysis .ant-modal {
        top: 0;
        width: 100vw !important;
        max-width: none;
        margin: 0;
    }

    .list-analysis .ant-modal-content {
        height: 100dvh;
        padding: 16px;
        border-radius: 0;
    }

    .list-analysis .ant-modal-body {
        max-height: calc(100dvh - 80px);
    }
}
</style>
