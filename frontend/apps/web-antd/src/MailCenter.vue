<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';

import { $t as tr } from '@vben/locales';

import { Alert, Button, Input, InputPassword, Tabs, Tag } from 'ant-design-vue';

import SettingsActions from './components/settings/SettingsActions.vue';
import SettingsField from './components/settings/SettingsField.vue';
import { usePlatform } from './platform';
import { me, permissions, username } from './session';
const props = defineProps<{
    label?: string;
    smtp?: boolean;
    target?: number;
}>();

const emit = defineEmits<{ changed: [] }>();

const { api } = usePlatform();

type Config = {
    from: string;
    host: string;
    name: string;
    port: number;
    username: string;
};
type Snapshot = {
    email?: string;
    enabled: boolean;
    pending?: string;
    settings?: Config | null;
    version: string;
};
const other = computed(
    () =>
        props.target !== undefined &&
        String(props.target) !== me.value?.account,
);
const can = (verb: string) =>
    permissions.value.includes(me.value?.panel + '.manage.smtp.' + verb);
const base = props.smtp ? 'manage/smtp/' : 'manage/mailbox/';
const busy = ref(false);
const error = ref('');
const notice = ref('');
const state = ref<Snapshot>();
const defaults: Config = {
    host: '',
    port: 465,
    username: '',
    from: '',
    name: '',
};
const config = ref<Config>({ ...defaults });
const code = ref('');
const email = ref('');
const otp = ref('');
const password = ref('');
const secret = ref('');
const needsSecret = computed(() => {
    const saved = state.value?.settings;
    return (
        !saved ||
        saved.host !== config.value.host.toLowerCase() ||
        saved.port !== Number(config.value.port) ||
        saved.username !== config.value.username
    );
});
const dirty = computed(
    () =>
        !!secret.value ||
        JSON.stringify(config.value) !==
            JSON.stringify(state.value?.settings ?? defaults),
);
const key = 'vma:mail-tab:' + me.value?.panel + ':' + me.value?.account;
const tab = ref('basic');
function reset() {
    config.value = { ...(state.value?.settings ?? defaults) };
    secret.value = notice.value = error.value = '';
}
if (props.smtp) {
    try {
        const saved = localStorage.getItem(key);
        if (saved === 'test' && can('test')) tab.value = saved;
    } catch {
        /* Storage is optional. */
    }
}
watch(tab, (value) => {
    notice.value = error.value = '';
    try {
        localStorage.setItem(key, value);
    } catch {
        /* Storage is optional. */
    }
});
async function load() {
    state.value = undefined;
    try {
        const data = await api<Snapshot>(base + 'read');
        state.value = data;
        if (data.settings) config.value = { ...data.settings };
    } catch (error_) {
        error.value = (error_ as Error).message;
    }
}
async function submit(action: 'edit' | 'send' | 'test' | 'verify') {
    if (!state.value || busy.value) return;
    busy.value = true;
    notice.value = error.value = '';
    const proof = {
        login: username.value,
        password: password.value,
        ...(otp.value ? { otp: otp.value } : {}),
    };
    let values: object;
    if (action === 'edit')
        values = {
            ...config.value,
            port: Number(config.value.port),
            ...(secret.value ? { secret: secret.value } : {}),
        };
    else if (action === 'verify')
        values = { email: email.value, code: code.value, ...proof };
    else
        values = {
            email: email.value,
            ...(other.value ? { id: props.target } : {}),
        };
    try {
        await api(base + action, {
            ...values,
            version: state.value.version,
            reason:
                action === 'edit'
                    ? undefined
                    : (
                          {
                              send: tr('business.sendEmailVerificationCode'),
                              verify: tr('business.confirmEmailOwnership'),
                              test: tr('business.testEmailService'),
                          } as const
                      )[action],
        });
        notice.value = {
            edit: tr('business.mailSettingsSaved'),
            test: tr('business.smtpAcceptedTheMessageCheckYour'),
            send: other.value
                ? tr('business.askTheUserToSignIn')
                : tr('business.codeSentToTheMailServer'),
            verify: tr('business.emailVerifiedForPasswordRecovery'),
        }[action];

        if (action === 'verify') email.value = '';
        emit('changed');
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        password.value = otp.value = secret.value = code.value = '';
        if (!props.smtp || notice.value) await load();
        busy.value = false;
    }
}
onMounted(load);
</script>
<template>
    <header v-if="smtp" class="card-box mb-3 px-5 py-4">
        <h2 class="text-lg font-semibold">{{ tr('business.smtpSettings') }}</h2>
    </header>
    <section class="card-box grid gap-4 p-5" :class="{ mail: smtp }">
        <Tabs v-if="smtp" v-model:active-key="tab" class="min-w-0">
            <Tabs.TabPane
                key="basic"
                :disabled="busy"
                :tab="tr('business.smtpBasic')"
            />
            <Tabs.TabPane
                v-if="can('test')"
                key="test"
                :disabled="busy"
                :tab="tr('business.smtpTest')"
            />
        </Tabs>

        <div v-if="!smtp" class="flex flex-wrap items-center gap-3">
            <h2 class="text-lg font-semibold">
                {{
                    other
                        ? tr('business.inviteToVerifyEmail') + label
                        : tr('business.emailVerification')
                }}
            </h2>
            <Tag v-if="state" :color="state.enabled ? 'green' : 'default'">
                {{
                    state.enabled
                        ? tr('business.mailServiceEnabled')
                        : tr('business.mailServiceDisabled')
                }}
            </Tag>
        </div>
        <Alert v-if="notice" type="success" :message="notice" show-icon />
        <Alert v-if="error" type="error" :message="error" show-icon />
        <template v-if="state">
            <template v-if="smtp && tab === 'basic'">
                <form
                    class="grid min-w-0 gap-[18px]"
                    @submit.prevent="submit('edit')"
                >
                    <fieldset
                        :disabled="busy || !can('edit')"
                        class="grid min-w-0 gap-[18px]"
                    >
                        <SettingsField
                            required
                            :label="tr('business.smtpHost')"
                            :hint="tr('business.helpHost')"
                        >
                            <Input
                                required
                                v-model:value.trim="config.host"
                                placeholder="smtp.example.com"
                                autocomplete="off"
                            />
                        </SettingsField>

                        <SettingsField
                            required
                            :label="tr('business.smtpPort')"
                            :hint="
                                tr('business.helpPort', {
                                    mode:
                                        Number(config.port) === 465
                                            ? 'TLS'
                                            : 'STARTTLS',
                                })
                            "
                        >
                            <Input
                                v-model:value.number="config.port"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                max="65535"
                                step="1"
                                required
                            />
                        </SettingsField>
                        <SettingsField
                            required
                            :label="tr('business.smtpUsername')"
                            :hint="tr('business.helpUser')"
                        >
                            <Input
                                required
                                v-model:value="config.username"
                                autocomplete="off"
                            />
                        </SettingsField>
                        <SettingsField
                            :required="needsSecret"
                            :label="tr('business.smtpPasswordOrAppPassword')"
                            :hint="tr('business.enterAppPassword')"
                        >
                            <InputPassword
                                :required="needsSecret"
                                v-model:value="secret"
                                autocomplete="new-password"
                            />
                        </SettingsField>
                        <SettingsField
                            required
                            :label="tr('business.senderEmail')"
                            :hint="tr('business.helpFrom')"
                        >
                            <Input
                                required
                                v-model:value.trim="config.from"
                                type="email"
                            />
                        </SettingsField>
                        <SettingsField
                            required
                            :label="tr('business.senderName')"
                            :hint="tr('business.helpName')"
                        >
                            <Input
                                required
                                v-model:value="config.name"
                                :maxlength="64"
                            />
                        </SettingsField>
                    </fieldset>
                    <SettingsActions v-if="can('edit')">
                        <Button
                            type="primary"
                            html-type="submit"
                            :disabled="busy || !dirty"
                        >
                            {{ tr('business.save') }}
                        </Button>
                        <Button :disabled="busy || !dirty" @click="reset">
                            {{ tr('business.reset') }}
                        </Button>
                    </SettingsActions>
                </form>
            </template>
            <template v-else-if="!smtp">
                <p v-if="!other">
                    {{ tr('business.currentEmail') }}&#x3000;{{
                        state.email || tr('business.noEmailLinked')
                    }}
                    <Tag v-if="state.email" color="green">
                        {{ tr('business.verified') }}
                    </Tag>
                </p>
                <p v-if="!other && state.pending">
                    {{ tr('business.pending') }}&#x3000;{{ state.pending
                    }}{{ tr('business.checkTheFullAddressBeforeEntering') }}
                </p>
                <p v-if="!state.enabled" class="text-muted-foreground">
                    {{ tr('business.enableSMTPInSystemSettingsFirst') }}
                </p>
                <div v-else class="grid gap-3">
                    <label>
                        {{
                            other
                                ? tr('business.userEmail')
                                : tr('business.newEmailAddress')
                        }}
                        <Input
                            type="email"
                            v-model:value.trim="email"
                            :placeholder="
                                tr('business.enterTheFullEmailAddress')
                            "
                            autocomplete="off"
                        />
                    </label>
                    <Button
                        class="justify-self-start"
                        :disabled="busy || !email"
                        @click="submit('send')"
                    >
                        {{ tr('business.sendCode') }}
                    </Button>
                    <label v-if="!other && state.pending">
                        {{ tr('business.emailVerificationCode') }}
                        <Input
                            v-model:value.trim="code"
                            autocomplete="one-time-code"
                            :maxlength="8"
                            :placeholder="tr('business.hint8Digits')"
                        />
                    </label>
                </div>
            </template>
            <template v-if="!smtp && !other && state.pending && state.enabled">
                <div class="grid gap-4 md:grid-cols-2">
                    <label>
                        {{ tr('business.signInPassword') }}
                        <InputPassword
                            autocomplete="current-password"
                            v-model:value="password"
                            :placeholder="tr('business.verifyYourIdentity')"
                        />
                    </label>
                    <label>
                        {{ tr('business.googleAuthenticatorCode') }}
                        <Input
                            autocomplete="one-time-code"
                            v-model:value="otp"
                            :maxlength="6"
                            :placeholder="tr('business.requiredIfConfigured')"
                        />
                    </label>
                </div>
                <Button
                    type="primary"
                    class="justify-self-start"
                    :loading="busy"
                    :disabled="!password || !email || code.length !== 8"
                    @click="submit('verify')"
                >
                    {{ tr('business.confirm') }}
                </Button>
            </template>
            <div
                v-if="smtp && tab === 'test' && can('test')"
                class="grid min-w-0 gap-[18px]"
            >
                <SettingsField
                    v-if="state.settings"
                    :label="tr('business.senderEmail')"
                    :hint="tr('business.smtpSavedSender')"
                >
                    <span class="break-all">{{ state.settings.from }}</span>
                </SettingsField>
                <SettingsField
                    required
                    :label="tr('business.testRecipient')"
                    :hint="
                        tr(
                            dirty || !state.settings
                                ? 'business.smtpSaveFirst'
                                : 'business.sendUsingSavedSMTPSettings',
                        )
                    "
                >
                    <Input type="email" v-model:value.trim="email" />
                </SettingsField>
                <SettingsActions>
                    <Button
                        type="primary"
                        :disabled="busy || dirty || !email || !state.settings"
                        @click="submit('test')"
                    >
                        {{ tr('business.sendTestEmail') }}
                    </Button>
                </SettingsActions>
            </div>
        </template>
    </section>
</template>
<style scoped>
label {
    display: grid;
    gap: 6px;
    min-width: 0;
}

section {
    max-width: 960px;
    margin-top: 12px;
}

fieldset {
    min-width: 0;
}

.mail {
    grid-template-columns: minmax(0, 1fr);
    gap: 20px;
    min-width: 0;
    max-width: none;
    padding: 0 22px 24px;
    margin: 0;
}

.mail :deep(.ant-tabs-nav) {
    margin-bottom: 0;
}

@media (max-width: 640px) {
    .mail {
        padding: 0 14px 18px;
    }
}
</style>
