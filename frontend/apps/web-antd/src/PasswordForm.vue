<script setup lang="ts">
import { onMounted, ref } from 'vue';

import { $t as tr } from '@vben/locales';

import { Alert, Button, Input, InputPassword } from 'ant-design-vue';

import { api, signedOut, username } from './session';
const status = ref<{ enabled: boolean; revision: number }>();
defineExpose({
    get submitting() {
        return busy.value;
    },
});
const busy = ref(false);
const error = ref('');
const next = ref('');
const old = ref('');
const otp = ref('');
const repeat = ref('');
async function init() {
    old.value = next.value = repeat.value = otp.value = error.value = '';
    status.value = undefined;
    try {
        status.value = await api('security/status');
    } catch (error_) {
        error.value = (error_ as Error).message;
    }
}
onMounted(init);

async function change() {
    if (!status.value || busy.value) return;
    if (!/^[\u0021-\u007E]{14,64}$/.test(next.value))
        return (error.value = tr('business.use1464ASCIICharactersWithout'));
    if (next.value === old.value)
        return (error.value = tr('business.chooseADifferentPassword'));
    if (next.value !== repeat.value)
        return (error.value = tr('business.passwordsDoNotMatch'));
    busy.value = true;
    try {
        await api('security/password', {
            username: username.value,
            password: old.value,
            new_password: next.value,
            new_password_confirmation: repeat.value,
            revision: status.value.revision,
            ...(status.value.enabled ? { otp: otp.value } : {}),
        });
        signedOut(tr('business.passwordChangedSignInAgainOn'));
    } catch (error_) {
        error.value = (error_ as Error).message;
        otp.value = '';
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <section>
        <p class="text-muted-foreground mb-6 mt-2">
            {{ tr('business.changingYourPasswordSignsYouOut') }}
        </p>
        <form class="grid gap-5" @submit.prevent="change">
            <input type="hidden" autocomplete="username" :value="username" />
            <label>
                {{ tr('business.currentPassword') }}
                <InputPassword
                    v-model:value="old"
                    required
                    autocomplete="current-password"
                    :placeholder="tr('business.enterCurrentPassword')"
                />
            </label>
            <label>
                {{ tr('business.newPassword') }}
                <InputPassword
                    v-model:value="next"
                    required
                    autocomplete="new-password"
                    :placeholder="tr('business.hint1464ASCIILettersDigitsOr')"
                />
            </label>
            <label>
                {{ tr('business.confirmNewPassword') }}
                <InputPassword
                    v-model:value="repeat"
                    required
                    autocomplete="new-password"
                    :placeholder="tr('business.repeatNewPassword')"
                />
            </label>
            <label v-if="status?.enabled">
                {{ tr('business.googleAuthenticatorCode') }}
                <Input
                    v-model:value="otp"
                    required
                    autocomplete="one-time-code"
                    :maxlength="6"
                    :placeholder="tr('business.enterAFreshSixDigitCode')"
                />
            </label>
            <Alert v-if="error" type="error" show-icon :message="error" />
            <Button
                class="justify-self-start"
                type="primary"
                html-type="submit"
                :loading="busy"
                :disabled="!status"
            >
                {{ tr('business.savePassword') }}
            </Button>
        </form>
    </section>
</template>
<style scoped>
label {
    display: grid;
    gap: 8px;
}
</style>
