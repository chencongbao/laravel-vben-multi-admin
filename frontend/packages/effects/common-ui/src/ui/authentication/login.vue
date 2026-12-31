<script setup lang="ts">
import type { Recordable } from "@vben/types";

import type { VbenFormSchema } from "@vben-core/form-ui";

import type { AuthenticationProps } from "./types";

import { computed, onMounted, reactive, ref, watch } from "vue";
import { useRouter } from "vue-router";

import { $t } from "@vben/locales";

import { useVbenForm } from "@vben-core/form-ui";
import { VbenButton, VbenCheckbox } from "@vben-core/shadcn-ui";

import Title from "./auth-title.vue";
import ThirdPartyLogin from "./third-party-login.vue";

interface Props extends AuthenticationProps {
    rememberScope?: string;
    formSchema?: VbenFormSchema[];
}

defineOptions({
    name: "AuthenticationLogin",
});

const props = withDefaults(defineProps<Props>(), {
    codeLoginPath: "/auth/code-login",
    forgetPasswordPath: "/auth/forget-password",
    formSchema: () => [],
    loading: false,
    qrCodeLoginPath: "/auth/qrcode-login",
    registerPath: "/auth/register",
    showCodeLogin: true,
    showForgetPassword: true,
    showQrcodeLogin: true,
    showRegister: true,
    showRememberMe: true,
    showThirdPartyLogin: true,
    submitButtonText: "",
    subTitle: "",
    title: "",
});

const emit = defineEmits<{
    submit: [Recordable<any>];
}>();

const [Form, formApi] = useVbenForm(
    reactive({
        commonConfig: {
            hideLabel: true,
            hideRequiredMark: true,
        },
        schema: computed(() => props.formSchema),
        showDefaultActions: false,
    }),
);
const router = useRouter();

const REMEMBER_ME_KEY = `REMEMBER_ME_USERNAME_${props.rememberScope || location.hostname}`;

function remembered() {
    try {
        return props.showRememberMe ? localStorage.getItem(REMEMBER_ME_KEY) || "" : "";
    } catch {
        return "";
    }
}
const localUsername = remembered();
const rememberMe = ref(!!localUsername);
function saveRemembered(username: string) {
    if (!props.showRememberMe) return;
    try {
        if (rememberMe.value && username) localStorage.setItem(REMEMBER_ME_KEY, username);
        else localStorage.removeItem(REMEMBER_ME_KEY);
    } catch {
        /* Storage can be disabled by the browser. */
    }
}
watch(rememberMe, (checked) => {
    if (!checked) saveRemembered("");
});
async function handleSubmit() {
    const { valid } = await formApi.validate();
    const values = await formApi.getValues();
    if (valid) {
        if (!props.rememberScope) saveRemembered(values.username);
        emit("submit", values);
    }
}

function handleGo(path: string) {
    router.push(path);
}

onMounted(() => {
    if (localUsername) {
        formApi.setFieldValue("username", localUsername);
    }
});

defineExpose({
    saveRemembered,
    getFormApi: () => formApi,
});
</script>

<template>
    <div @keydown.enter.prevent="handleSubmit">
        <slot name="title">
            <Title>
                <slot name="title">
                    {{ title || `${$t("authentication.welcomeBack")} 👋🏻` }}
                </slot>
                <template #desc>
                    <span class="text-muted-foreground">
                        <slot name="subTitle">
                            {{ subTitle || $t("authentication.loginSubtitle") }}
                        </slot>
                    </span>
                </template>
            </Title>
        </slot>

        <Form />
        <slot name="after-form" />

        <div v-if="showRememberMe || showForgetPassword" class="mb-6 flex justify-between">
            <div class="flex-center">
                <VbenCheckbox v-if="showRememberMe" v-model="rememberMe" name="rememberMe">
                    {{ $t("authentication.rememberMe") }}
                </VbenCheckbox>
            </div>

            <button
                type="button"
                v-if="showForgetPassword"
                class="vben-link text-sm font-normal"
                @click="handleGo(forgetPasswordPath)"
            >
                {{ $t("authentication.forgetPassword") }}
            </button>
        </div>
        <VbenButton
            :class="{
                'cursor-wait': loading,
            }"
            :loading="loading"
            aria-label="login"
            class="w-full"
            @click="handleSubmit"
        >
            {{ submitButtonText || $t("common.login") }}
        </VbenButton>

        <div
            v-if="showCodeLogin || showQrcodeLogin"
            class="mt-4 mb-2 flex items-center justify-between"
        >
            <VbenButton
                v-if="showCodeLogin"
                class="w-1/2"
                variant="outline"
                @click="handleGo(codeLoginPath)"
            >
                {{ $t("authentication.mobileLogin") }}
            </VbenButton>
            <VbenButton
                v-if="showQrcodeLogin"
                class="ml-4 w-1/2"
                variant="outline"
                @click="handleGo(qrCodeLoginPath)"
            >
                {{ $t("authentication.qrcodeLogin") }}
            </VbenButton>
        </div>

        <!-- 第三方登录 -->
        <slot name="third-party-login">
            <ThirdPartyLogin v-if="showThirdPartyLogin" />
        </slot>

        <slot name="to-register">
            <div v-if="showRegister" class="mt-3 text-center text-sm">
                {{ $t("authentication.accountTip") }}
                <span class="vben-link text-sm font-normal" @click="handleGo(registerPath)">
                    {{ $t("authentication.createAccount") }}
                </span>
            </div>
        </slot>
    </div>
</template>
