<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';

import { VbenButton } from '@vben/common-ui';
import { $t } from '@vben/locales';

import { Alert, Input, InputPassword } from 'ant-design-vue';

import { base } from './panel';
import { api, error, success } from './session';

const router = useRouter();
const code = ref('');
const confirm = ref('');
const email = ref('');
const password = ref('');
const busy = ref(false);
const sent = ref(false);
const message = ref('');
function back() {
    error.value = '';
    void router.replace(base + '/login');
}
async function submit() {
    if (busy.value) return;
    message.value = '';
    const reset = sent.value;
    if (reset && password.value !== confirm.value) {
        message.value = $t('access.mismatch');
        return;
    }
    busy.value = true;
    try {
        if (reset) {
            await api('password/reset', {
                email: email.value,
                code: code.value.trim(),
                password: password.value,
                password_confirmation: confirm.value,
            });
            success.value = $t('access.resetSuccess');
            back();
        } else {
            await api('password/request', { email: email.value });
            sent.value = true;
        }
    } catch (error_) {
        const status = (error_ as { status?: number }).status;
        if (status === 429) message.value = $t('access.limited');
        else if (!status || status >= 500)
            message.value = $t('access.recoveryUnavailable');
        else
            message.value = reset
                ? $t('access.checkCode')
                : $t('access.checkEmail');
    } finally {
        busy.value = false;
        password.value = confirm.value = '';
    }
}
</script>
<template>
    <form class="grid gap-5" @submit.prevent="submit">
        <h1 class="text-3xl font-bold">{{ $t('access.forgot') }}</h1>
        <p class="text-muted-foreground">
            {{ sent ? $t('access.resetInstructions') : $t('access.emailHint') }}
        </p>
        <Input
            v-model:value.trim="email"
            type="email"
            size="large"
            autocomplete="email"
            required
            :disabled="sent || busy"
            :maxlength="254"
            :placeholder="$t('access.email')"
        />
        <template v-if="sent">
            <Input
                v-model:value="code"
                size="large"
                required
                autocomplete="one-time-code"
                :placeholder="$t('access.resetCode')"
                :maxlength="32"
            />
            <p class="text-sm text-muted-foreground">
                {{ $t('access.passwordRules') }}
            </p>
            <InputPassword
                v-model:value="password"
                required
                size="large"
                autocomplete="new-password"
                :minlength="14"
                :maxlength="64"
                :placeholder="$t('access.newPassword')"
            />
            <InputPassword
                v-model:value="confirm"
                required
                size="large"
                autocomplete="new-password"
                :placeholder="$t('access.confirmPassword')"
                :maxlength="64"
            />
            <button
                type="button"
                class="vben-link"
                :disabled="busy"
                @click="
                    sent = false;
                    code = password = confirm = message = '';
                "
            >
                {{ $t('access.resend') }}
            </button>
        </template>
        <Alert v-if="message" type="error" :message="message" show-icon />
        <VbenButton type="submit" :loading="busy">
            {{ sent ? $t('access.reset') : $t('access.sendCode') }}
        </VbenButton>
        <button type="button" class="vben-link" :disabled="busy" @click="back">
            {{ $t('access.back') }}
        </button>
    </form>
</template>
