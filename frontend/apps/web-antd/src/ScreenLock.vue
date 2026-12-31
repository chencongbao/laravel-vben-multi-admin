<script setup lang="ts">
import { ref } from "vue";
import { Button, Input, InputPassword, Alert } from "ant-design-vue";
import { LockKeyhole } from "@vben/icons";
import { logo, brandName } from "./panel";
import { username, unlockScreen, unlockOtp, logout, error } from "./session";
import { english } from "./loginLocale";
const pass = ref(""),
    code = ref(""),
    busy = ref(false);
async function submit() {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    try {
        await unlockScreen(pass.value, code.value);
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        pass.value = code.value = "";
        busy.value = false;
    }
}
</script>
<template>
    <main class="fixed inset-0 grid place-items-center overflow-auto bg-background-deep p-6">
        <form class="card-box grid w-full max-w-sm gap-5 p-8 shadow-lg" @submit.prevent="submit">
            <img class="size-16 justify-self-center rounded-xl" :src="logo" :alt="brandName" />
            <div class="text-center">
                <h1 class="text-xl font-semibold">{{ username }}</h1>
                <p class="mt-2 flex items-center justify-center gap-2 text-muted-foreground">
                    <LockKeyhole class="size-4" />{{ english ? "Screen locked" : "已锁屏" }}
                </p>
            </div>
            <input type="hidden" autocomplete="username" :value="username" />
            <InputPassword
                v-model:value="pass"
                autofocus
                autocomplete="current-password"
                required
                size="large"
                :placeholder="english ? 'Account password' : '请输入密码'"
            />
            <Input
                v-if="unlockOtp"
                v-model:value="code"
                required
                :maxlength="6"
                inputmode="numeric"
                autocomplete="one-time-code"
                :placeholder="english ? 'Google Authenticator code' : 'Google 动态验证码'"
            />
            <Alert v-if="error" type="error" :message="error" />
            <Button type="primary" size="large" html-type="submit" :loading="busy">{{
                english ? "Unlock" : "解锁"
            }}</Button>
            <Button type="link" :disabled="busy" @click="logout">{{
                english ? "Sign out" : "退出登录"
            }}</Button>
        </form>
    </main>
</template>
