<script setup lang="ts">
import LoginChallenge from "./LoginChallenge.vue";
import { computed, ref } from "vue";
import { AuthenticationLogin, z } from "@vben/common-ui";
import { Alert } from "ant-design-vue";
import { panel, base } from "./panel";
import { english } from "./loginLocale";
import { pending, username, password, otp, error, success, login } from "./session";
const form = ref<InstanceType<typeof AuthenticationLogin>>();
const challenge = ref<InstanceType<typeof LoginChallenge>>();
const schema = computed(() => [
    {
        component: "VbenInput",
        formItemClass: "pb-6",
        fieldName: "username",
        label: english.value ? "Username" : "账号",
        componentProps: {
            placeholder: english.value ? "Enter your username" : "请输入账号",
            autocomplete: "username",
        },
        rules: z
            .string()
            .min(1, english.value ? "Enter your username" : "请输入账号")
            .max(128),
    },
    {
        component: "VbenInputPassword",
        formItemClass: "pb-6",
        fieldName: "password",
        label: english.value ? "Password" : "密码",
        componentProps: {
            placeholder: english.value ? "Enter your password" : "请输入密码",
            autocomplete: "current-password",
        },
        rules: z
            .string()
            .min(1, english.value ? "Enter your password" : "请输入密码")
            .max(512),
    },
    ...(panel.login_captcha
        ? []
        : [
              {
                  component: "VbenInput",
                  formItemClass: "pb-6",
                  fieldName: "otp",
                  label: english.value ? "Google Authenticator code" : "Google 动态验证码",
                  componentProps: {
                      placeholder: english.value
                          ? "Google Authenticator code (if enabled)"
                          : "Google 动态验证码（已绑定时必填）",
                      inputmode: "numeric",
                      autocomplete: "one-time-code",
                      maxlength: 6,
                  },
                  rules: z
                      .string()
                      .regex(
                          /^(?:[0-9]{6})?$/,
                          english.value ? "Enter the six-digit code" : "请输入六位验证码",
                      )
                      .optional(),
              },
          ]),
]);
async function submit(data: Record<string, string>) {
    if (pending.value) return;
    let proof = "";
    if (panel.login_captcha) {
        error.value = success.value = "";
        proof = (await challenge.value?.ask("captcha")) || "";
        if (!proof || !form.value) return;
        if (proof === "disabled") proof = "";
    }
    username.value = data.username ?? "";
    password.value = data.password ?? "";
    otp.value = data.otp ?? "";
    const instance = form.value;
    if (await login(proof, () => challenge.value!.ask("otp")))
        instance?.saveRemembered(data.username ?? "");
    await form.value
        ?.getFormApi()
        .setValues(panel.login_captcha ? { password: "" } : { password: "", otp: "" });
}
</script>
<template>
    <div>
        <LoginChallenge v-if="panel.login_captcha" ref="challenge" />
        <AuthenticationLogin
            :key="String(english)"
            ref="form"
            :form-schema="schema"
            :loading="pending"
            :show-code-login="false"
            :forget-password-path="base + '/forgot-password'"
            :show-qrcode-login="false"
            :show-register="false"
            :remember-scope="panel.id"
            :show-third-party-login="false"
            @submit="submit"
            ><template #after-form
                ><Alert
                    v-if="error || success"
                    class="mb-4"
                    :type="error ? 'error' : 'success'"
                    :message="error || success"
                    show-icon /></template
        ></AuthenticationLogin>
    </div>
</template>
