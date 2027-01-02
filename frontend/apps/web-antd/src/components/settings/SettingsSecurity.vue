<script setup lang="ts">
import { $t } from '@vben/locales';

import { Input, InputPassword } from 'ant-design-vue';

import SettingsField from './SettingsField.vue';
defineProps<{ busy: boolean; factor: boolean; optionalCode?: boolean }>();
const reason = defineModel<string>('reason', { required: true });
const password = defineModel<string>('password', { required: true });
const otp = defineModel<string>('otp', { required: true });
</script>
<template>
    <div class="grid min-w-0 gap-[18px] border-t pt-5">
        <SettingsField
            required
            :label="$t('business.reasonForChange')"
            :hint="$t('business.explainTheChangeWithoutSensitiveData')"
        >
            <Input
                required
                :disabled="busy"
                v-model:value.trim="reason"
                :maxlength="64"
            />
        </SettingsField>
        <SettingsField
            required
            :label="$t('business.accountPassword')"
            :hint="$t('business.helpPassword')"
        >
            <InputPassword
                required
                :disabled="busy"
                v-model:value="password"
                autocomplete="current-password"
            />
        </SettingsField>
        <SettingsField
            v-if="factor"
            :required="!optionalCode"
            :label="$t('business.googleAuthenticatorCode')"
            :hint="$t('business.helpOtp')"
        >
            <Input
                :required="!optionalCode"
                :disabled="busy"
                autocomplete="one-time-code"
                inputmode="numeric"
                :maxlength="6"
                v-model:value="otp"
            />
        </SettingsField>
    </div>
</template>
