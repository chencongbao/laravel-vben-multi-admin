<script setup lang="ts">
import { ref } from "vue";
import { useRouter } from "vue-router";
import { VbenButton } from "@vben/common-ui";
import { Alert, Input, InputPassword } from "ant-design-vue";
import { api, error, success } from "./session";
import { base } from "./panel";
import { english as en } from "./loginLocale";
const router = useRouter();
const email = ref(""),
    code = ref(""),
    password = ref(""),
    confirm = ref("");
const busy = ref(false),
    sent = ref(false),
    message = ref("");
function back() {
    error.value = "";
    void router.replace(base + "/login");
}
async function submit() {
    if (busy.value) return;
    message.value = "";
    const reset = sent.value;
    if (reset && password.value !== confirm.value) {
        message.value = en.value ? "Passwords do not match" : "两次输入的密码不一致";
        return;
    }
    busy.value = true;
    try {
        if (reset) {
            await api("password/reset", {
                email: email.value,
                code: code.value.trim(),
                password: password.value,
                password_confirmation: confirm.value,
            });
            success.value = en.value
                ? "Password reset. Please sign in again."
                : "密码已重置，请重新登录。";
            back();
        } else {
            await api("password/request", { email: email.value });
            sent.value = true;
        }
    } catch (e) {
        const status = (e as { status?: number }).status;
        if (status === 429)
            message.value = en.value
                ? "Too many requests. Try again in a minute."
                : "操作频繁，请稍后再试。";
        else if (!status || status >= 500)
            message.value = en.value
                ? "Recovery is unavailable. Contact the administrator."
                : "暂未开通邮箱找回或服务不可用，请联系管理员。";
        else
            message.value = reset
                ? en.value
                    ? "Check your reset code and password."
                    : "请检查重置码是否有效及密码格式。"
                : en.value
                  ? "Check your email address."
                  : "请检查邮箱格式。";
    } finally {
        busy.value = false;
        password.value = confirm.value = "";
    }
}
</script>
<template>
    <form class="grid gap-5" @submit.prevent="submit">
        <h1 class="text-3xl font-bold">{{ en ? "Reset password" : "找回密码" }}</h1>
        <p class="text-muted-foreground">
            {{
                sent
                    ? en
                        ? "If the email matches a verified account, enter the code sent to it within 15 minutes."
                        : "若邮箱已绑定并验证，请在 15 分钟内输入邮件中的重置码。"
                    : en
                      ? "Enter the verified email for this portal."
                      : "请输入当前后台账号已验证的邮箱。"
            }}
        </p>
        <Input
            v-model:value.trim="email"
            type="email"
            size="large"
            autocomplete="email"
            required
            :disabled="sent || busy"
            :maxlength="254"
            :placeholder="en ? 'Email' : '邮箱地址'"
        />
        <template v-if="sent">
            <Input
                v-model:value="code"
                size="large"
                required
                autocomplete="one-time-code"
                :placeholder="en ? 'Email reset code' : '邮箱重置码'"
                :maxlength="32"
            />
            <p class="text-sm text-muted-foreground">
                {{
                    en
                        ? "Use 14–64 ASCII characters."
                        : "新密码长度为 14 至 64 位，使用英文、数字或半角符号。"
                }}
            </p>
            <InputPassword
                v-model:value="password"
                required
                size="large"
                autocomplete="new-password"
                :minlength="14"
                :maxlength="64"
                :placeholder="en ? 'New password' : '新密码'"
            />
            <InputPassword
                v-model:value="confirm"
                required
                size="large"
                autocomplete="new-password"
                :placeholder="en ? 'Confirm password' : '确认新密码'"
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
                {{ en ? "Change email or resend" : "更换邮箱或重新发送" }}
            </button>
        </template>
        <Alert v-if="message" type="error" :message="message" show-icon />
        <VbenButton type="submit" :loading="busy">{{
            sent ? (en ? "Reset password" : "重置密码") : en ? "Send reset code" : "发送重置码"
        }}</VbenButton>
        <button type="button" class="vben-link" :disabled="busy" @click="back">
            {{ en ? "Back to login" : "返回登录" }}
        </button>
    </form>
</template>
