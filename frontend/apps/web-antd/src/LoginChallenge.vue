<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue';

import { $t, $te } from '@vben/locales';

import { Button, Input } from 'ant-design-vue';

import AppModal from './components/AppModal.vue';
import { activeLocale } from './languages';
import { panel } from './panel';
import { usePlatform } from './platform';
const { api } = usePlatform();

type Renderer = (
    box: HTMLElement,
    type: string,
    receive: (res: {
        code: number;
        data?: { id?: string; preview?: boolean };
    }) => void,
    level: () => void,
    endpoints: {
        hint: (text?: string) => string | undefined;
        question: unknown;
        retry: () => void;
        submit: (data: object) => Promise<unknown>;
        translate: (key: string) => string;
    },
) => Promise<void>;
const client = window as Window & { enhancedCaptcha?: Renderer };
const root = panel.api_prefix + '/captcha/';
const box = ref<HTMLElement>();
const busy = ref(false);
const qr = ref('');
const code = ref('');
const message = ref('');
const step = ref<'' | 'captcha' | 'otp'>('');
let resolve: ((value: string) => void) | undefined;
let generation = 0;
let preview = '';
let active: AbortController | undefined;
async function request(action: string, data: object, signal: AbortSignal) {
    if (preview)
        return api<any>(
            'manage/security/' + (action === 'gen' ? 'preview' : 'check'),
            data,
            signal,
        );
    const result = await fetch(root + action, {
        method: 'POST',
        credentials: 'omit',
        signal,
        redirect: 'error',
        headers: {
            'Accept-Language': activeLocale.value,
            'Content-Type': 'application/json',
            Accept: 'application/json',
        },
        body: JSON.stringify(data),
    });
    if (!result.ok) throw new Error($t('access.unavailable'));
    return result.json();
}
function finish(value = '') {
    generation++;
    active?.abort();
    active = undefined;
    const done = resolve;
    resolve = undefined;
    qr.value = '';
    step.value = '';
    message.value = code.value = '';
    done?.(value);
}
onBeforeUnmount(() => finish());
async function refresh() {
    const current = ++generation;
    active?.abort();
    const controller = new AbortController();
    active = controller;
    const { signal } = controller;
    busy.value = true;
    message.value = '';
    const node = document.createElement('div');
    box.value?.replaceChildren(node);
    const timeout = window.setTimeout(() => {
        if (current !== generation) return;
        generation++;
        step.value = 'captcha';
        controller.abort();
        node.replaceChildren();
        busy.value = false;
        message.value = $t('captcha.requestFailed');
    }, 15_000);
    signal.addEventListener('abort', () => clearTimeout(timeout), {
        once: true,
    });
    try {
        const question = await request(
            'gen',
            preview ? { type: preview } : {},
            signal,
        );
        if (current !== generation) return;
        if (!preview && question.code === 204) {
            finish('disabled');
            return;
        }
        step.value = 'captcha';
        await nextTick();
        if (!box.value || current !== generation) return;
        box.value.replaceChildren(node);
        if (question.code !== 200) throw new Error($t('access.unavailable'));
        if (!client.enhancedCaptcha)
            await new Promise<void>((ok, fail) => {
                const script = document.createElement('script');
                script.src = root + 'client';
                const cancel = () => {
                    script.remove();
                    fail(new Error($t('access.unavailable')));
                };
                signal.addEventListener('abort', cancel, { once: true });
                script.addEventListener('load', () => {
                    signal.removeEventListener('abort', cancel);
                    ok();
                });
                script.addEventListener('error', cancel, { once: true });
                document.head.append(script);
            });
        if (current !== generation) return;
        await client.enhancedCaptcha!(
            node,
            question.data.type,
            (res) => {
                if (current !== generation) return;
                if (preview && res.data?.preview) finish('preview');
                else if (res.code === 200 && res.data?.id) finish(res.data.id);
                else message.value = $t('access.challengeFailed');
            },
            () => {},
            {
                question,
                translate: (key) => $t('captcha.' + key),
                hint: (text) =>
                    text
                        ?.split(' → ')
                        .map((part) =>
                            $te('captcha.hints.' + part)
                                ? $t('captcha.hints.' + part)
                                : part,
                        )
                        .join(' → '),
                retry: () => {
                    if (current === generation) void refresh();
                },
                submit: async (data) => {
                    if (current !== generation)
                        throw new Error($t('access.unavailable'));
                    const timer = window.setTimeout(
                        () => controller.abort(),
                        15_000,
                    );
                    try {
                        return await request('check', data, signal);
                    } finally {
                        clearTimeout(timer);
                    }
                },
            },
        );
        if (current === generation && !node.querySelector('canvas'))
            throw new Error($t('access.unavailable'));
    } catch {
        if (current === generation) {
            step.value = 'captcha';
            node.replaceChildren();
            message.value = $t('access.unavailable');
        }
    } finally {
        clearTimeout(timeout);
        if (current === generation) busy.value = false;
    }
}
function ask(mode: 'captcha' | 'otp', type = '', image = ''): Promise<string> {
    if (resolve) return Promise.resolve('');
    return new Promise((done) => {
        qr.value = image;
        preview = type;
        resolve = done;
        step.value = mode === 'captcha' && !preview ? '' : mode;
        code.value = message.value = '';
        if (mode === 'captcha') void refresh();
        else
            void nextTick(() =>
                document.querySelector<HTMLInputElement>('#login-otp')?.focus(),
            );
    });
}
defineExpose({ ask });
</script>
<template>
    <AppModal
        :open="!!step"
        size="small"
        :width="374"
        :footer="false"
        :title="
            step === 'otp' ? $t('access.google') : $t('access.verification')
        "
        @close="finish()"
    >
        <div v-if="step === 'captcha'" class="pt-2">
            <div class="challenge" ref="box"></div>
            <div class="mt-3 flex items-center justify-between gap-3">
                <span role="status" class="text-sm text-muted-foreground">
                    {{ busy ? $t('access.loading') : message }}
                </span>
                <Button type="link" :disabled="busy" @click="refresh">
                    {{ $t('access.refreshChallenge') }}
                </Button>
            </div>
        </div>
        <form
            v-else-if="step === 'otp'"
            class="grid gap-4 pt-3"
            @submit.prevent="/^[0-9]{6}$/.test(code) && finish(code)"
        >
            <template v-if="qr">
                <p class="text-sm text-muted-foreground">
                    {{ $t('business.scanLogin') }}
                </p>
                <img
                    :src="qr"
                    class="mx-auto max-w-full rounded bg-white"
                    width="240"
                    height="240"
                    :alt="$t('business.googleAuthenticatorQRCode')"
                />
            </template>
            <label for="login-otp">{{ $t('access.timedCode') }}</label>
            <Input
                id="login-otp"
                v-model:value="code"
                size="large"
                inputmode="numeric"
                autocomplete="one-time-code"
                :maxlength="6"
            />
            <Button
                html-type="submit"
                type="primary"
                :disabled="!/^\d{6}$/.test(code)"
            >
                {{ qr ? $t('business.bindLogin') : $t('access.signIn') }}
            </Button>
        </form>
    </AppModal>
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
    gap: 6px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
}

.challenge :deep(.actions) {
    display: flex;
    gap: 12px;
    align-items: center;
    margin-top: 12px;
}

.challenge :deep(.actions input) {
    width: 120px;
    min-width: 0;
    padding: 5px;
    background: transparent;
    border: 1px solid #adb7ca;
    border-radius: 6px;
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
    margin-top: 6px;
    font-size: 13px;
}
</style>
