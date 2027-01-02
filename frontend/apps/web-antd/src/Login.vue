<script setup lang="ts">
import { computed, ref } from 'vue';

import { AuthenticationLogin, z } from '@vben/common-ui';
import { $t } from '@vben/locales';

import { Alert } from 'ant-design-vue';

import { activeLocale } from './languages';
import LoginChallenge from './LoginChallenge.vue';
import { base, panel } from './panel';
import {
    error,
    login,
    otp,
    password,
    pending,
    success,
    username,
} from './session';
const form = ref<InstanceType<typeof AuthenticationLogin>>();
const challenge = ref<InstanceType<typeof LoginChallenge>>();
const schema = computed(() => [
    {
        component: 'VbenInput',
        formItemClass: 'pb-6',
        fieldName: 'username',
        label: $t('access.username'),
        componentProps: {
            placeholder: $t('access.usernameHint'),
            autocomplete: 'username',
        },
        rules: z.string().min(1, $t('access.usernameHint')).max(128),
    },
    {
        component: 'VbenInputPassword',
        formItemClass: 'pb-6',
        fieldName: 'password',
        label: $t('access.password'),
        componentProps: {
            placeholder: $t('access.passwordHint'),
            autocomplete: 'current-password',
        },
        rules: z.string().min(1, $t('access.passwordHint')).max(512),
    },
    ...(panel.login_captcha
        ? []
        : [
              {
                  component: 'VbenInput',
                  formItemClass: 'pb-6',
                  fieldName: 'otp',
                  label: $t('access.otp'),
                  componentProps: {
                      placeholder: $t('access.otpOptional'),
                      inputmode: 'numeric',
                      autocomplete: 'one-time-code',
                      maxlength: 6,
                  },
                  rules: z
                      .string()
                      .regex(/^(?:[0-9]{6})?$/, $t('access.otpHint'))
                      .optional(),
              },
          ]),
]);
async function submit(data: Record<string, string>) {
    if (pending.value) return;
    let proof = '';
    if (panel.login_captcha) {
        error.value = success.value = '';
        proof = (await challenge.value?.ask('captcha')) || '';
        if (!proof || !form.value) return;
        if (proof === 'disabled') proof = '';
    }
    username.value = data.username ?? '';
    password.value = data.password ?? '';
    otp.value = data.otp ?? '';
    const instance = form.value;
    if (await login(proof, () => challenge.value!.ask('otp')))
        instance?.saveRemembered(data.username ?? '');
    await form.value
        ?.getFormApi()
        .setValues(
            panel.login_captcha ? { password: '' } : { password: '', otp: '' },
        );
}
</script>
<template>
    <div>
        <LoginChallenge v-if="panel.login_captcha" ref="challenge" />
        <AuthenticationLogin
            :key="activeLocale"
            ref="form"
            :form-schema="schema"
            :loading="pending"
            :show-code-login="false"
            :show-forget-password="panel.modules?.password_reset !== false"
            :forget-password-path="`${base}/forgot-password`"
            :show-qrcode-login="false"
            :show-register="false"
            :remember-scope="panel.id"
            :show-third-party-login="false"
            @submit="submit"
        >
            <template #after-form>
                <Alert
                    v-if="error || success"
                    class="mb-4"
                    :type="error ? 'error' : 'success'"
                    :message="error || success"
                    show-icon
                />
            </template>
        </AuthenticationLogin>
    </div>
</template>
