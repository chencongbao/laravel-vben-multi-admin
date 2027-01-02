<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

import { $t } from '@vben/locales';

import {
    Alert,
    Button,
    Input,
    InputNumber,
    message,
    Select,
    Switch,
} from 'ant-design-vue';

import { bt, sourceName } from './blacklist';
import { usePlatform } from './platform';
import { permissions } from './session';
const { api } = usePlatform();

type Policy = {
    allowlist_exempt: boolean;
    durations: number[];
    enabled: boolean;
    minutes: number;
    revision: number;
    threshold: number;
};
const policies = ref<Record<string, Policy>>({});
const panel = ref('');
const reason = ref('');
const busy = ref(false);
const error = ref('');
const options = computed(() =>
    Object.keys(policies.value).map((value) => ({
        value,
        label: sourceName(value),
    })),
);
const policy = computed(() => policies.value[panel.value]);
const edit = computed(() =>
    permissions.value.includes(
        'admin.manage.protection.' + panel.value + '.edit',
    ),
);
const disabled = computed(() => busy.value || !edit.value);
async function load() {
    busy.value = true;
    error.value = reason.value = '';
    try {
        const response = await api<{ policies: Record<string, Policy> }>(
            'manage/protection/read',
        );
        policies.value = response.policies;
        if (!policies.value[panel.value])
            panel.value = Object.keys(policies.value)[0] ?? '';
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
onMounted(load);
async function save() {
    if (!policy.value || disabled.value || !reason.value.trim()) return;
    busy.value = true;
    error.value = '';
    const id = panel.value;
    try {
        policies.value[id] = await api<Policy>('manage/protection/edit', {
            ...policy.value,
            panel_id: id,
            reason: reason.value.trim(),
        });
        reason.value = '';
        message.success($t('business.saved'));
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <form class="card-box grid min-w-0 gap-5 p-4 sm:p-6" @submit.prevent="save">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold">{{ bt('policy') }}</h2>
            <Select
                v-if="options.length > 0"
                v-model:value="panel"
                class="min-w-40"
                :disabled="busy"
                :options="options"
                @change="reason = error = ''"
            />
        </header>
        <Alert v-if="error" type="error" show-icon :message="error" />
        <template v-if="policy">
            <div class="grid gap-4 md:grid-cols-2">
                <label class="flex items-center gap-3">
                    <Switch
                        v-model:checked="policy.enabled"
                        :disabled="disabled"
                    />
                    {{ bt('auto') }}
                </label>
                <label class="flex items-center gap-3">
                    <Switch
                        v-model:checked="policy.allowlist_exempt"
                        :disabled="disabled"
                    />
                    {{ bt('allowlist_exempt') }}
                </label>
            </div>
            <p class="text-muted-foreground text-sm">
                {{ bt('allowlist_hint') }}
            </p>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="grid gap-2">
                    {{ bt('minutes') }}
                    <InputNumber
                        v-model:value="policy.minutes"
                        :min="1"
                        :max="1440"
                        :precision="0"
                        :disabled="disabled"
                        style="width: 100%"
                    />
                </label>
                <label class="grid gap-2">
                    {{ bt('threshold') }}
                    <InputNumber
                        v-model:value="policy.threshold"
                        :min="2"
                        :max="100"
                        :precision="0"
                        :disabled="disabled"
                        style="width: 100%"
                    />
                </label>
            </div>
            <p class="text-muted-foreground text-sm">{{ bt('levels') }}</p>
            <div class="grid gap-4 sm:grid-cols-3">
                <label
                    v-for="(_, i) in policy.durations"
                    :key="i"
                    class="grid gap-2"
                >
                    {{ bt(`level${i}`) }}
                    <InputNumber
                        v-model:value="policy.durations[i]"
                        :min="0"
                        :max="525600"
                        :precision="0"
                        :disabled="disabled"
                        style="width: 100%"
                    />
                </label>
            </div>
            <template v-if="edit">
                <Input
                    v-model:value="reason"
                    :placeholder="bt('reason')"
                    :maxlength="160"
                    :disabled="busy"
                />
                <Button
                    type="primary"
                    html-type="submit"
                    class="justify-self-start"
                    :disabled="!reason.trim()"
                    :loading="busy"
                >
                    {{ bt('save_policy') }}
                </Button>
            </template>
        </template>
    </form>
</template>
