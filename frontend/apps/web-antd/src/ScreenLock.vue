<script setup lang="ts">
import { ref } from 'vue';

import { LockKeyhole } from '@vben/icons';
import { $t } from '@vben/locales';

import { Alert, Button, Input, InputPassword } from 'ant-design-vue';

import { brandName, logo } from './panel';
import { error, logout, unlockOtp, unlockScreen, username } from './session';

const busy = ref(false);
const code = ref('');
const pass = ref('');
async function submit() {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        await unlockScreen(pass.value, code.value);
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        pass.value = code.value = '';
        busy.value = false;
    }
}
</script>
<template>
    <main
        class="fixed inset-0 grid place-items-center overflow-auto bg-background-deep p-6"
    >
        <form
            class="card-box grid w-full max-w-sm gap-5 p-8 shadow-lg"
            @submit.prevent="submit"
        >
            <img
                class="size-16 justify-self-center rounded-xl"
                :src="logo"
                :alt="brandName"
            />
            <div class="text-center">
                <h1 class="text-xl font-semibold">{{ username }}</h1>
                <p
                    class="mt-2 flex items-center justify-center gap-2 text-muted-foreground"
                >
                    <LockKeyhole class="size-4" />
                    {{ $t('access.locked') }}
                </p>
            </div>
            <input type="hidden" autocomplete="username" :value="username" />
            <InputPassword
                v-model:value="pass"
                autofocus
                autocomplete="current-password"
                required
                size="large"
                :placeholder="$t('access.accountPassword')"
            />
            <Input
                v-if="unlockOtp"
                v-model:value="code"
                required
                :maxlength="6"
                inputmode="numeric"
                autocomplete="one-time-code"
                :placeholder="$t('access.otp')"
            />
            <Alert v-if="error" type="error" :message="error" />
            <Button
                type="primary"
                size="large"
                html-type="submit"
                :loading="busy"
            >
                {{ $t('access.unlock') }}
            </Button>
            <Button type="link" :disabled="busy" @click="logout">
                {{ $t('access.logout') }}
            </Button>
        </form>
    </main>
</template>
