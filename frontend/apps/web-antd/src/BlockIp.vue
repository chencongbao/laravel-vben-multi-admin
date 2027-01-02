<script setup lang="ts">
import { computed, ref } from 'vue';

import { $t } from '@vben/locales';

import { Alert, Input, message, Select } from 'ant-design-vue';

import { bt, sources } from './blacklist';
import AppModal from './components/AppModal.vue';
import { api, me } from './session';
const props = defineProps<{
    ip?: string;
    logId?: number;
    release?: number;
    source?: string;
}>();
const emit = defineEmits<{ close: []; saved: [] }>();
const address = ref(props.ip ?? '');
const targets = ref<string[]>([props.source ?? sources.value[0]?.value ?? '']);
const duration = ref(1440);
const until = ref('');
const reason = ref('');
const remark = ref('');
const busy = ref(false);
const error = ref('');
const options = computed(() =>
    me.value?.super_admin
        ? [...sources.value, { label: bt('global'), value: '*' }]
        : sources.value,
);
const title = computed(() => bt(props.release ? 'release' : 'block'));
async function submit() {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        if (props.release)
            await api('blacklist/release', {
                ids: [props.release],
                reason: reason.value.trim(),
            });
        else {
            let end = null;
            if (duration.value === -1)
                end = until.value.replace('T', ' ') + ':00';
            else if (duration.value !== 0)
                end = new Date(Date.now() + duration.value * 60_000)
                    .toISOString()
                    .slice(0, 19)
                    .replace('T', ' ');
            await api('blacklist/block', {
                ...(props.logId
                    ? { log_id: props.logId, source: props.source }
                    : { ip: address.value.trim() }),
                panels: targets.value,
                until: end,
                reason: reason.value.trim(),
                remark: remark.value.trim(),
            });
        }
        message.success($t('business.saved'));
        emit('saved');
        emit('close');
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <AppModal
        open
        :loading="busy"
        :title="title"
        :ok-text="title"
        :ok-button-props="{
            danger: !release,
            disabled:
                !reason.trim() ||
                !address.trim() ||
                (!release &&
                    (targets.length === 0 || (duration === -1 && !until))),
        }"
        @confirm="submit"
        @close="emit('close')"
    >
        <div class="grid gap-4 py-3">
            <Alert v-if="error" type="error" :message="error" />
            <label>
                IP
                <Input
                    v-model:value="address"
                    :disabled="!!logId || !!release"
                    :maxlength="45"
                />
            </label>
            <template v-if="!release">
                <label class="grid gap-1">
                    {{ bt('scope') }}
                    <Select
                        mode="multiple"
                        v-model:value="targets"
                        :options="
                            options.map((o) => ({
                                ...o,
                                disabled:
                                    o.value === '*'
                                        ? targets.some((x) => x !== '*')
                                        : targets.includes('*'),
                            }))
                        "
                    />
                </label>
                <label class="grid gap-1">
                    {{ bt('duration') }}
                    <Select
                        v-model:value="duration"
                        :options="
                            [10, 30, 60, 360, 1440, 10080, 43200, 0, -1].map(
                                (value) => ({
                                    value,
                                    label: bt(`time${value}`),
                                }),
                            )
                        "
                    />
                </label>
                <label v-if="duration === -1">
                    {{ bt('expires_at') }} UTC
                    <Input type="datetime-local" v-model:value="until" />
                </label>
            </template>
            <label>
                {{ bt('reason') }}
                <Input v-model:value="reason" :maxlength="160" />
            </label>
            <label v-if="!release">
                {{ bt('remark') }}
                <Input v-model:value="remark" :maxlength="255" />
            </label>
        </div>
    </AppModal>
</template>
