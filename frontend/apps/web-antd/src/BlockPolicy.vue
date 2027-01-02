<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

import { $t } from '@vben/locales';

import { Alert, message, Select, Switch } from 'ant-design-vue';

import { bt, sourceName } from './blacklist';
import SettingsField from './components/settings/SettingsField.vue';
import SettingsNumber from './components/settings/SettingsNumber.vue';
import SettingsPage from './components/settings/SettingsPage.vue';
import SettingsSaveActions from './components/settings/SettingsSaveActions.vue';
import { usePlatform } from './platform';
import { permissions } from './session';
const { api } = usePlatform();

type Policy = {
    allowlist_exempt: boolean;
    bind_ip: boolean;
    durations: number[];
    enabled: boolean;
    mandatory: boolean;
    minutes: number;
    policy_version: string;
    require_totp: boolean;
    revision: number;
    single_session: boolean;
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
const saved = ref<Record<string, Policy>>({});
function copyPolicy(value: Policy): Policy {
    return { ...value, durations: [...value.durations] };
}
const dirty = computed(
    () =>
        JSON.stringify(policy.value) !==
        JSON.stringify(saved.value[panel.value]),
);
function reset() {
    const original = saved.value[panel.value];
    if (!original || disabled.value) return;
    policies.value[panel.value] = copyPolicy(original);
    error.value = '';
}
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
        for (const [id, value] of Object.entries(response.policies))
            saved.value[id] = copyPolicy(value);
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
    if (!policy.value || disabled.value || !dirty.value) return;
    busy.value = true;
    error.value = '';
    const id = panel.value;
    try {
        const result = await api<Policy>('manage/protection/edit', {
            enabled: policy.value.enabled,
            allowlist_exempt: policy.value.allowlist_exempt,
            minutes: policy.value.minutes,
            threshold: policy.value.threshold,
            durations: policy.value.durations,
            revision: policy.value.revision,
            bind_ip: policy.value.bind_ip,
            single_session: policy.value.single_session,
            require_totp: policy.value.require_totp,
            policy_version: policy.value.policy_version,
            panel_id: id,
        });
        policies.value[id] = result;
        saved.value[id] = copyPolicy(result);
        message.success($t('business.saved'));
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <SettingsPage
        :title="$t('business.securityCenter')"
        active="protection"
        :tabs="[{ key: 'protection', label: bt('policy') }]"
    >
        <template #tabActions>
            <Select
                v-model:value="panel"
                class="w-28 sm:w-40"
                :disabled="busy"
                :options="options"
                @change="error = ''"
            />
        </template>
        <form class="grid min-w-0 gap-[18px]" @submit.prevent="save">
            <Alert v-if="error" type="error" show-icon :message="error" />
            <template v-if="policy">
                <SettingsField
                    compact
                    :label="$t('business.googleTwoFactorAuthentication')"
                    :hint="
                        policy.mandatory
                            ? $t('business.forcedPolicy')
                            : $t('business.bindingPolicy')
                    "
                >
                    <Switch
                        v-model:checked="policy.require_totp"
                        :disabled="
                            disabled ||
                            policy.mandatory ||
                            !permissions.includes('admin.manage.security.edit')
                        "
                    />
                </SettingsField>
                <SettingsField
                    compact
                    :label="$t('business.bindIp')"
                    :hint="$t('business.bindIpHint')"
                >
                    <Switch
                        v-model:checked="policy.bind_ip"
                        :disabled="disabled"
                    />
                </SettingsField>
                <SettingsField
                    compact
                    :label="$t('business.singleSession')"
                    :hint="$t('business.singleSessionHint')"
                >
                    <Switch
                        v-model:checked="policy.single_session"
                        :disabled="disabled"
                    />
                </SettingsField>
                <SettingsField
                    compact
                    :label="bt('auto')"
                    :hint="$t('business.helpBlock')"
                >
                    <Switch
                        v-model:checked="policy.enabled"
                        :disabled="disabled"
                    />
                </SettingsField>
                <template v-if="policy.enabled">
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
                    <p class="text-muted-foreground text-sm">
                        {{ bt('levels') }}
                    </p>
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
                </template>
                <SettingsSaveActions
                    v-if="edit"
                    :busy="busy"
                    :dirty="dirty"
                    @reset="reset"
                />
            </template>
        </form>
    </SettingsPage>
</template>
