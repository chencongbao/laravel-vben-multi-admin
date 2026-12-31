<script setup lang="ts">
import { ref, nextTick, onBeforeUnmount } from "vue";
import { Modal, Button, Input } from "ant-design-vue";
import { api } from "./session";
import { panel } from "./panel";
import { $t, $te } from "@vben/locales";
import { english } from "./loginLocale";
type Renderer = (
    box: HTMLElement,
    type: string,
    receive: (res: { code: number; data?: { id?: string; preview?: boolean } }) => void,
    level: () => void,
    endpoints: {
        translate: (key: string) => string;
        hint: (text?: string) => string | undefined;
        question: unknown;
        submit: (data: object) => Promise<unknown>;
    },
) => Promise<void>;
const client = window as Window & { enhancedCaptcha?: Renderer };
const root = panel.api_prefix + "/captcha/";
const step = ref<"captcha" | "otp" | "">(""),
    box = ref<HTMLElement>(),
    message = ref(""),
    code = ref(""),
    busy = ref(false);
let resolve: ((value: string) => void) | undefined;
let generation = 0;
let preview = "";
async function request(action: string, data: object) {
    if (preview)
        return api<any>("manage/security/" + (action === "gen" ? "preview" : "check"), data);
    const result = await fetch(root + action, {
        method: "POST",
        credentials: "omit",
        headers: {
            "Accept-Language": english.value ? "en-US" : "zh-CN",
            "Content-Type": "application/json",
            Accept: "application/json",
        },
        body: JSON.stringify(data),
    });
    return result.json();
}
function finish(value = "") {
    generation++;
    const done = resolve;
    resolve = undefined;
    step.value = "";
    message.value = code.value = "";
    done?.(value);
}
onBeforeUnmount(() => finish());
async function refresh() {
    const current = ++generation;
    busy.value = true;
    message.value = "";
    await nextTick();
    if (!box.value || current !== generation) return;
    const node = document.createElement("div");
    box.value.replaceChildren(node);
    try {
        const question = await request("gen", preview ? { type: preview } : {});
        if (current !== generation) return;
        if (!preview && question.code === 204) {
            finish("disabled");
            return;
        }
        if (question.code !== 200) throw Error();
        if (!client.enhancedCaptcha)
            await new Promise<void>((ok, fail) => {
                const script = document.createElement("script");
                script.src = root + "client";
                script.onload = () => ok();
                script.onerror = fail;
                document.head.append(script);
            });
        if (current !== generation) return;
        await client.enhancedCaptcha!(
            node,
            question.data.type,
            (res) => {
                if (current !== generation) return;
                if (preview && res.data?.preview) finish("preview");
                else if (res.code === 200 && res.data?.id) finish(res.data.id);
                else
                    message.value = english.value
                        ? "Verification failed. Try a new puzzle."
                        : "验证未通过，请换一题重试";
            },
            () => {},
            {
                question,
                translate: (key) => $t("captcha." + key),
                hint: (text) =>
                    text
                        ?.split(" → ")
                        .map((part) =>
                            $te("captcha.hints." + part) ? $t("captcha.hints." + part) : part,
                        )
                        .join(" → "),
                submit: (data) => request("check", data),
            },
        );
        if (current === generation && !node.querySelector("canvas")) throw Error();
    } catch {
        if (current === generation) {
            node.replaceChildren();
            message.value = english.value
                ? "Unable to load. Please retry."
                : "暂时无法加载验证，请稍后重试";
        }
    } finally {
        if (current === generation) busy.value = false;
    }
}
function ask(mode: "captcha" | "otp", type = ""): Promise<string> {
    if (resolve) return Promise.resolve("");
    return new Promise((done) => {
        preview = type;
        resolve = done;
        step.value = mode;
        code.value = message.value = "";
        if (mode === "captcha") void refresh();
        else void nextTick(() => document.querySelector<HTMLInputElement>("#login-otp")?.focus());
    });
}
defineExpose({ ask });
</script>
<template>
    <Modal
        :open="!!step"
        :footer="null"
        :width="370"
        centered
        :mask-closable="false"
        :title="
            step === 'otp'
                ? english
                    ? 'Google Authenticator'
                    : 'Google 双重认证'
                : english
                  ? 'Security verification'
                  : '安全验证'
        "
        @cancel="finish()"
    >
        <div v-if="step === 'captcha'" class="pt-2">
            <div class="challenge" ref="box"></div>
            <div class="mt-3 flex items-center justify-between gap-3">
                <span role="status" class="text-sm text-muted-foreground">{{
                    busy ? (english ? "Loading…" : "加载中…") : message
                }}</span>
                <Button type="link" :disabled="busy" @click="refresh">{{
                    english ? "New puzzle" : "换一题"
                }}</Button>
            </div>
        </div>
        <form
            v-else-if="step === 'otp'"
            class="grid gap-4 pt-3"
            @submit.prevent="/^[0-9]{6}$/.test(code) && finish(code)"
        >
            <label for="login-otp">{{
                english
                    ? "Enter the six-digit code within 60 seconds."
                    : "请在 60 秒内输入 Google 验证器中的 6 位动态验证码。"
            }}</label>
            <Input
                id="login-otp"
                v-model:value="code"
                size="large"
                inputmode="numeric"
                autocomplete="one-time-code"
                :maxlength="6"
            />
            <Button html-type="submit" type="primary" :disabled="!/^\d{6}$/.test(code)">{{
                english ? "Sign in" : "确认登录"
            }}</Button>
        </form>
    </Modal>
</template>
<style scoped>
.challenge {
    min-height: 150px;
}
.challenge :deep(canvas) {
    display: block;
    width: 100%;
    height: auto;
    touch-action: none;
    cursor: grab;
    border-radius: 8px;
}
.challenge :deep(canvas:active) {
    cursor: grabbing;
}
.challenge :deep(.prompt) {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
    margin-bottom: 12px;
}
.challenge :deep(.actions) {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-top: 12px;
}
.challenge :deep(.actions input) {
    min-width: 0;
    border: 1px solid #adb7ca;
    border-radius: 6px;
    padding: 5px;
    width: 120px;
    background: transparent;
}
.challenge :deep(.actions button) {
    color: hsl(var(--primary));
    cursor: pointer;
}
.challenge :deep(.prompt img) {
    max-width: 42%;
    object-fit: contain;
}
.challenge :deep(.feedback) {
    font-size: 13px;
    margin-top: 6px;
}
</style>
