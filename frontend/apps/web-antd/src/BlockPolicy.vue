<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

import { $t } from '@vben/locales';

import { Alert, message, Select, Switch } from 'ant-design-vue';

import { bt, sourceName } from './blacklist';
import SettingsField from './components/settings/SettingsField.vue';
import SettingsFooter from './components/settings/SettingsFooter.vue';
import SettingsNumber from './components/settings/SettingsNumber.vue';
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
    error.value = '';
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
    if (!policy.value || disabled.value) return;
    busy.value = true;
    error.value = '';
    const id = panel.value;
    try {
        policies.value[id] = await api<Policy>('manage/protection/edit', {
            ...policy.value,
            panel_id: id,
        });
        message.success($t('business.saved'));
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <form
        class="card-box grid min-w-0 gap-[18px] p-4 sm:p-6"
        @submit.prevent="save"
    >
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold">{{ bt('policy') }}</h2>
            <Select
                v-if="options.length > 0"
                v-model:value="panel"
                class="min-w-40"
                :disabled="busy"
                :options="options"
                @change="error = ''"
            />
        </header>
        <Alert v-if="error" type="error" show-icon :message="error" />
        <template v-if="policy">
            <SettingsField
                compact
                :label="bt('auto')"
                :hint="$t('business.helpBlock')"
            >
                <Switch v-model:checked="policy.enabled" :disabled="disabled" />
            </SettingsField>
            <SettingsField
                compact
                :label="bt('allowlist_exempt')"
                :hint="bt('allowlist_hint')"
            >
                <Switch
                    v-model:checked="policy.allowlist_exempt"
                    :disabled="disabled"
                />
            </SettingsField>
            <SettingsField
                compact
                grouped
                required
                :label="bt('minutes')"
                :hint="$t('business.helpWindow')"
            >
                <SettingsNumber
                    v-model:value="policy.minutes"
                    :label="bt('minutes')"
                    :min="1"
                    :max="1440"
                    :disabled="disabled"
                />
            </SettingsField>
            <SettingsField
                compact
                grouped
                required
                :label="bt('threshold')"
                :hint="$t('business.helpThreshold')"
            >
                <SettingsNumber
                    v-model:value="policy.threshold"
                    :label="bt('threshold')"
                    :min="2"
                    :max="100"
                    :disabled="disabled"
                />
            </SettingsField>
            <p class="text-muted-foreground text-sm">{{ bt('levels') }}</p>
            <SettingsField
                v-for="(_, i) in policy.durations"
                :key="i"
                compact
                grouped
                required
                :label="bt(`level${i}`)"
                :hint="$t('business.helpDuration')"
            >
                <SettingsNumber
                    v-model:value="policy.durations[i]"
                    :label="bt(`level${i}`)"
                    :min="0"
                    :max="525600"
                    :disabled="disabled"
                />
            </SettingsField>
            <template v-if="edit">
                <SettingsFooter submit :busy="busy">
                    {{ bt('save_policy') }}
                </SettingsFooter>
            </template>
        </template>
    </form>
</template>
