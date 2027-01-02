<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

import { $t as tr } from '@vben/locales';

import {
    Alert,
    Button,
    Input,
    InputNumber,
    InputPassword,
    message,
    Switch,
} from 'ant-design-vue';

import LoginChallenge from './LoginChallenge.vue';
import { loginName } from './loginLocale';
import { panel } from './panel';
import { usePlatform } from './platform';
import { permissions, username } from './session';
const { api } = usePlatform();

type Policy = {
    available: string[];
    enabled: boolean;
    failures: number;
    mandatory: boolean;
    minutes: number;
    mode: string;
    proof_ttl: number;
    require_totp: boolean;
    risk: boolean;
    ttl: number;
    types: string[];
    version: string;
};
const busy = ref(false);
const error = ref('');
const factor = ref(false);
const otp = ref('');
const password = ref('');
const policy = ref<Policy>();
const reason = ref('');
const dialog = ref<InstanceType<typeof LoginChallenge>>();
const edit = computed(() =>
    permissions.value.includes(panel.id + '.manage.security.edit'),
);
const names = computed<Record<string, string>>(() => ({
    SLIDER_V2: tr('business.hint2dSlider'),
    CURVE2: tr('business.curveSlider2'),
    ROTATE: tr('business.rotation'),
    PUZZLE: tr('business.tilePuzzle'),
    SLIDER: tr('business.sliderPuzzle'),
    CONCAT: tr('business.slideToRestore'),
    WORD_IMAGE_CLICK: tr('business.selectCharacters'),
    RISE: tr('business.risingCurve'),
    DRAW: tr('business.drawCurve'),
    CURVE: tr('business.curveSlider'),
    CURVE3: tr('business.curveSlider3'),
    ANGLE: tr('business.angle'),
    SCRATCH: tr('business.scratchCard'),
    ICON: tr('business.selectIcons'),
    ORDER: tr('business.wordOrder'),
    MEANING: tr('business.meaning'),
}));
const modes = computed(
    () =>
        [
            ['fixed', tr('business.fixed')],
            ['random', tr('business.random')],
            ['smart', tr('business.adaptive')],
        ] as const,
);
const fields = computed(
    () =>
        [
            ['ttl', tr('business.challengeLifetimeSeconds'), 30, 300],
            ['proof_ttl', tr('business.proofLifetimeSeconds'), 30, 300],
            ['failures', tr('business.failureLimit'), 3, 20],
            ['minutes', tr('business.lockDurationMinutes'), 1, 60],
        ] as const,
);
async function read() {
    busy.value = true;
    error.value = reason.value = password.value = otp.value = '';
    try {
        const [data, status] = await Promise.all([
            api<Policy>('manage/security/read'),
            api<{ enabled: boolean }>('security/status'),
        ]);
        policy.value = data;
        factor.value = status.enabled;
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
onMounted(read);
function choose(mode: string) {
    const p = policy.value!;
    p.mode = mode;
    if (mode === 'fixed') p.types = p.types.slice(0, 1);
    if (mode === 'smart') p.risk = true;
}
function toggle(key: string) {
    const p = policy.value!;
    if (p.mode === 'fixed') p.types = [key];
    else if (!p.types.includes(key)) p.types.push(key);
    else if (p.types.length > 1) p.types = p.types.filter((k) => k !== key);
}
async function preview(key: string) {
    if (await dialog.value?.ask('captcha', key))
        message.success(names.value[key] + tr('business.passed'));
}
async function save() {
    if (!edit.value || busy.value || !policy.value) return;
    busy.value = true;
    error.value = '';
    const {
        available: _available,
        mandatory: _mandatory,
        ...data
    } = policy.value;
    try {
        policy.value = await api<Policy>('manage/security/edit', {
            ...data,
            reason: reason.value,
            login: username.value,
            password: password.value,
            ...(factor.value ? { otp: otp.value } : {}),
        });
        reason.value = '';
        message.success(tr('business.securitySettingsSaved'));
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
        otp.value = password.value = '';
    }
}
</script>
<template>
    <LoginChallenge ref="dialog" />
    <form class="card-box grid gap-5 p-6" @submit.prevent="save">
        <header class="flex items-center justify-between">
            <div>
                <h2 class="text-lg font-semibold">
                    {{ tr('business.signInSecurity') }}
                </h2>
                <p class="text-muted-foreground mt-1">
                    {{ loginName }}
                    {{ tr('business.changesTakeEffectImmediatelyRestartAny') }}
                </p>
            </div>
            <Button :disabled="busy" @click="read">
                {{ tr('business.reload') }}
            </Button>
        </header>
        <template v-if="policy">
            <div class="flex flex-wrap gap-6 border-t pt-4">
                <label>
                    <Switch
                        v-model:checked="policy.enabled"
                        :disabled="!edit || busy"
                    />
                    {{ tr('business.behaviorVerification') }}
                </label>
                <label>
                    <Switch
                        v-model:checked="policy.risk"
                        :disabled="!edit || busy || policy.mode === 'smart'"
                    />
                    {{ tr('business.gestureAnalysis') }}
                </label>
                <label>
                    <Switch
                        v-model:checked="policy.require_totp"
                        :disabled="!edit || busy || policy.mandatory"
                    />
                    {{ tr('business.requireGoogleTwoFactorAuthentication') }}
                </label>
            </div>
            <Alert
                v-if="!policy.enabled || !policy.risk || policy.require_totp"
                type="warning"
                show-icon
                :message="
                    [
                        !policy.enabled
                            ? tr('business.signInWillSkipBehaviorVerification')
                            : '',
                        !policy.risk
                            ? tr(
                                  'business.disablingAnalysisTurnsOffGestureScoring',
                              )
                            : '',
                        policy.require_totp
                            ? tr('business.usersMustSetUpGoogleAuthenticator')
                            : '',
                    ].join('')
                "
            />
            <div class="flex flex-wrap items-center gap-3">
                <strong>{{ tr('business.challengeMode') }}</strong>
                <button
                    v-for="[key, label] in modes"
                    :key="key"
                    type="button"
                    class="rounded-md border px-4 py-2"
                    :disabled="!edit || busy"
                    :class="
                        policy.mode === key
                            ? 'border-primary bg-primary/5 text-primary'
                            : ''
                    "
                    @click="choose(key)"
                >
                    {{ label }}
                </button>
            </div>
            <p class="text-muted-foreground">
                {{
                    policy.mode === 'fixed'
                        ? tr('business.useOneSelectedChallenge')
                        : policy.mode === 'smart'
                          ? tr(
                                'business.increaseDifficultyAfterFailuresFromThe',
                            )
                          : tr('business.chooseRandomlyFromSelectedChallenges')
                }}
                {{ tr('business.previewsCannotBeUsedToSign') }}
            </p>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div
                    v-for="k in policy.available"
                    :key="k"
                    class="flex items-center justify-between rounded-md border px-3 py-3"
                    :class="
                        policy.types.includes(k)
                            ? 'border-primary bg-primary/5'
                            : ''
                    "
                >
                    <label class="min-w-0 flex-1 cursor-pointer">
                        <input
                            :type="
                                policy.mode === 'fixed' ? 'radio' : 'checkbox'
                            "
                            :checked="policy.types.includes(k)"
                            :disabled="
                                busy ||
                                !edit ||
                                (policy.mode !== 'fixed' &&
                                    policy.types.length === 1 &&
                                    policy.types.includes(k))
                            "
                            @change="toggle(k)"
                        />
                        {{ names[k] }}
                    </label>
                    <button
                        type="button"
                        class="text-primary text-xs"
                        :aria-label="tr('business.preview') + names[k]"
                        @click="preview(k)"
                    >
                        {{ tr('business.preview') }}
                    </button>
                </div>
            </div>
            <div class="grid gap-4 border-t pt-5 sm:grid-cols-2 xl:grid-cols-4">
                <div
                    v-for="[k, label, min, max] in fields"
                    :key="k"
                    class="grid gap-2"
                >
                    {{ label }}
                    <InputNumber
                        v-model:value="policy[k]"
                        style="width: 100%"
                        :disabled="busy || !edit"
                        :precision="0"
                        :min="min"
                        :max="max"
                    />
                </div>
            </div>
            <p class="text-muted-foreground text-xs">
                {{ tr('business.failuresAreCountedByPanelAnd') }}
            </p>
            <template v-if="edit">
                <div class="grid gap-4 border-t pt-5 md:grid-cols-2">
                    <label class="field">
                        {{ tr('business.reasonForChange') }}
                        <Input
                            required
                            v-model:value.trim="reason"
                            :maxlength="64"
                        />
                    </label>
                    <label class="field">
                        {{ tr('business.accountPassword') }}
                        <InputPassword
                            required
                            v-model:value="password"
                            autocomplete="current-password"
                        />
                    </label>
                    <label v-if="factor" class="field">
                        {{ tr('business.googleAuthenticatorCode') }}
                        <Input
                            required
                            v-model:value="otp"
                            :maxlength="6"
                            autocomplete="one-time-code"
                        />
                    </label>
                </div>
                <Button
                    type="primary"
                    html-type="submit"
                    class="justify-self-start"
                    :loading="busy"
                >
                    {{ tr('business.saveSecuritySettings') }}
                </Button>
            </template>
        </template>
        <Alert v-if="error" type="error" show-icon :message="error" />
    </form>
</template>
<style scoped>
label {
    display: flex;
    gap: 9px;
    align-items: center;
}

.field {
    display: grid;
}

input {
    accent-color: hsl(var(--primary));
}
</style>
