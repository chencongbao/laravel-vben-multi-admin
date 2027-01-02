<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

import { $t as tr } from '@vben/locales';

import { Alert, Button, message, Select, Switch } from 'ant-design-vue';

import SettingsField from './components/settings/SettingsField.vue';
import SettingsFooter from './components/settings/SettingsFooter.vue';
import SettingsNumber from './components/settings/SettingsNumber.vue';
import SettingsPage from './components/settings/SettingsPage.vue';
import SettingsSaveActions from './components/settings/SettingsSaveActions.vue';
import LoginChallenge from './LoginChallenge.vue';
import { loginName } from './loginLocale';
import { panel } from './panel';
import { usePlatform } from './platform';
import { permissions } from './session';
const props = defineProps<{ captchaOnly?: boolean }>();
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
    trigger: 'after_failure' | 'always';
    ttl: number;
    types: string[];
    version: string;
};
const busy = ref(false);
const error = ref('');
const policy = ref<Policy>();
const tab = ref('basic');
const original = ref('');
const dirty = computed(
    () => !!policy.value && JSON.stringify(policy.value) !== original.value,
);
function clearInputs() {
    error.value = '';
}
function reset() {
    if (original.value) policy.value = JSON.parse(original.value);
    clearInputs();
}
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
    error.value = '';
    try {
        const data = await api<Policy>('manage/security/read');
        policy.value = data;
        original.value = JSON.stringify(data);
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
    if (
        !edit.value ||
        busy.value ||
        !policy.value ||
        (props.captchaOnly && !dirty.value)
    )
        return;
    busy.value = true;
    error.value = '';
    const {
        available: _available,
        mandatory: _mandatory,
        require_totp,
        ...data
    } = policy.value;
    try {
        policy.value = await api<Policy>(
            'manage/security/edit',
            props.captchaOnly ? data : { version: data.version, require_totp },
        );
        original.value = JSON.stringify(policy.value);
        clearInputs();
        message.success(tr('business.securitySettingsSaved'));
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <LoginChallenge v-if="captchaOnly" ref="dialog" />
    <SettingsPage
        v-model:active="tab"
        :title="captchaOnly ? tr('business.behaviorCaptcha') : undefined"
        :tabs="
            captchaOnly
                ? [
                      { key: 'basic', label: tr('business.captchaBasic') },
                      { key: 'types', label: tr('business.captchaTypes') },
                  ]
                : []
        "
    >
        <form class="grid min-w-0 gap-[18px]" @submit.prevent="save">
            <header
                v-if="!captchaOnly"
                class="flex items-center justify-between"
            >
                <div>
                    <h2 class="text-lg font-semibold">
                        {{ tr('business.signInSecurity') }}
                    </h2>
                    <p class="text-muted-foreground mt-1">
                        {{ loginName }}
                        {{
                            tr(
                                'business.changesTakeEffectImmediatelyRestartAny',
                            )
                        }}
                    </p>
                </div>
                <Button :disabled="busy" @click="read">
                    {{ tr('business.reload') }}
                </Button>
            </header>
            <template v-if="policy">
                <div
                    v-show="!captchaOnly || tab === 'basic'"
                    class="grid gap-[18px]"
                    :class="{ 'border-t pt-4': !captchaOnly }"
                >
                    <template v-if="captchaOnly">
                        <SettingsField
                            compact
                            :label="tr('business.enableCaptcha')"
                            :hint="
                                tr(
                                    policy.enabled
                                        ? 'business.helpCaptcha'
                                        : 'business.signInWillSkipBehaviorVerification',
                                )
                            "
                        >
                            <Switch
                                v-model:checked="policy.enabled"
                                :disabled="!edit || busy"
                            />
                        </SettingsField>
                        <SettingsField
                            v-if="policy.enabled"
                            :label="tr('business.captchaTrigger')"
                            :hint="
                                tr(
                                    policy.trigger === 'always'
                                        ? 'business.alwaysHint'
                                        : 'business.failureHint',
                                )
                            "
                        >
                            <Select
                                v-model:value="policy.trigger"
                                :disabled="!edit || busy"
                                :options="[
                                    {
                                        label: tr('business.alwaysCaptcha'),
                                        value: 'always',
                                    },
                                    {
                                        label: tr('business.failedCaptcha'),
                                        value: 'after_failure',
                                    },
                                ]"
                            />
                        </SettingsField>
                        <SettingsField
                            compact
                            :label="tr('business.gestureAnalysis')"
                            :hint="
                                tr(
                                    policy.risk
                                        ? 'business.helpRisk'
                                        : 'business.disablingAnalysisTurnsOffGestureScoring',
                                )
                            "
                        >
                            <Switch
                                v-model:checked="policy.risk"
                                :disabled="
                                    !edit || busy || policy.mode === 'smart'
                                "
                            />
                        </SettingsField>
                    </template>
                    <SettingsField
                        v-else
                        compact
                        :label="
                            tr('business.requireGoogleTwoFactorAuthentication')
                        "
                        :hint="tr('business.helpTotp')"
                    >
                        <Switch
                            v-model:checked="policy.require_totp"
                            :disabled="!edit || busy || policy.mandatory"
                        />
                    </SettingsField>
                </div>
                <Alert
                    v-if="!captchaOnly && policy.require_totp"
                    type="warning"
                    show-icon
                    :message="tr('business.usersMustSetUpGoogleAuthenticator')"
                />
                <template v-if="captchaOnly">
                    <div
                        v-show="tab === 'types'"
                        class="grid min-w-0 gap-[18px]"
                    >
                        <SettingsField
                            grouped
                            :label="tr('business.challengeMode')"
                            :hint="
                                policy.mode === 'fixed'
                                    ? tr('business.useOneSelectedChallenge')
                                    : policy.mode === 'smart'
                                      ? tr(
                                            'business.increaseDifficultyAfterFailuresFromThe',
                                        )
                                      : tr(
                                            'business.chooseRandomlyFromSelectedChallenges',
                                        )
                            "
                        >
                            <span class="flex flex-wrap gap-2">
                                <button
                                    v-for="[key, label] in modes"
                                    :key="key"
                                    :aria-pressed="policy.mode === key"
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
                            </span>
                        </SettingsField>
                        <div
                            class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4"
                        >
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
                                            policy.mode === 'fixed'
                                                ? 'radio'
                                                : 'checkbox'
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
                                    :aria-label="
                                        tr('business.preview') + names[k]
                                    "
                                    @click="preview(k)"
                                >
                                    {{ tr('business.preview') }}
                                </button>
                            </div>
                        </div>
                    </div>
                    <div v-show="tab === 'basic'" class="grid gap-[18px]">
                        <SettingsField
                            v-for="[k, label, min, max] in fields"
                            :key="k"
                            grouped
                            compact
                            required
                            :label="label"
                            :hint="tr(`business.help_${k}`)"
                        >
                            <SettingsNumber
                                v-model:value="policy[k]"
                                :label="label"
                                :min="min"
                                :max="max"
                                :disabled="busy || !edit"
                            />
                        </SettingsField>
                    </div>
                </template>
                <template v-if="edit && captchaOnly">
                    <SettingsSaveActions
                        :busy="busy"
                        :dirty="dirty"
                        @reset="reset"
                    />
                </template>
                <template v-else-if="edit">
                    <SettingsFooter submit :busy="busy">
                        {{ tr('business.saveSecuritySettings') }}
                    </SettingsFooter>
                </template>
            </template>
            <Alert v-if="error" type="error" show-icon :message="error" />
            <Button v-if="captchaOnly && !policy && !busy" @click="read">
                {{ tr('business.reload') }}
            </Button>
        </form>
    </SettingsPage>
</template>
<style scoped>
label {
    display: flex;
    gap: 9px;
    align-items: center;
}

input {
    accent-color: hsl(var(--primary));
}
</style>
