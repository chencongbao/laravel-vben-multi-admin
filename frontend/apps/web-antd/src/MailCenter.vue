<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

import { $t as tr } from '@vben/locales';

import {
    Alert,
    Button,
    Input,
    InputPassword,
    Select,
    Switch,
    Tag,
} from 'ant-design-vue';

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
    enabled: boolean;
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
const config = ref<Config>({
    host: '',
    port: 465,
    username: '',
    from: '',
    name: '',
    enabled: false,
});
const code = ref('');
const email = ref('');
const otp = ref('');
const password = ref('');
const reason = ref('');
const secret = ref('');
const dirty = computed(
    () =>
        !!secret.value ||
        JSON.stringify(config.value) !== JSON.stringify(state.value?.settings),
);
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
            ...proof,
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
                    ? reason.value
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
        reason.value = '';
        emit('changed');
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        password.value = otp.value = secret.value = code.value = '';
        await load();
        busy.value = false;
    }
}
onMounted(load);
</script>
<template>
    <section class="card-box grid gap-4 p-5">
        <div class="flex items-center gap-3">
            <h2 class="text-lg font-semibold">
                {{
                    smtp
                        ? tr('business.smtpSettings')
                        : other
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
            <template v-if="smtp">
                <p class="text-muted-foreground">
                    {{ tr('business.appliesToThisPanelAndOrganization') }}
                </p>
                <fieldset
                    :disabled="busy || !can('edit')"
                    class="grid gap-4 md:grid-cols-2"
                >
                    <label>
                        {{ tr('business.smtpHost') }}
                        <Input
                            v-model:value.trim="config.host"
                            placeholder="smtp.example.com"
                            autocomplete="off"
                        />
                    </label>
                    <label>
                        {{ tr('business.connectionType') }}
                        <Select
                            v-model:value="config.port"
                            :disabled="busy || !can('edit')"
                            :options="[
                                { label: 'TLS · 465', value: 465 },
                                { label: 'STARTTLS · 587', value: 587 },
                            ]"
                        />
                    </label>
                    <label>
                        {{ tr('business.smtpUsername') }}
                        <Input
                            v-model:value="config.username"
                            autocomplete="off"
                        />
                    </label>
                    <label>
                        {{ tr('business.smtpPasswordOrAppPassword') }}
                        <InputPassword
                            v-model:value="secret"
                            autocomplete="new-password"
                            :placeholder="
                                state.settings
                                    ? tr('business.leaveBlankToKeepItRe')
                                    : tr('business.enterAppPassword')
                            "
                        />
                    </label>
                    <label>
                        {{ tr('business.senderEmail') }}
                        <Input v-model:value.trim="config.from" type="email" />
                    </label>
                    <label>
                        {{ tr('business.senderName') }}
                        <Input v-model:value="config.name" :maxlength="64" />
                    </label>
                    <div>
                        {{ tr('business.enableMailService') }}
                        <Switch
                            :disabled="busy || !can('edit')"
                            v-model:checked="config.enabled"
                        />
                    </div>
                    <label v-if="can('edit')">
                        {{ tr('business.changeReason') }}
                        <Input
                            v-model:value="reason"
                            :placeholder="
                                tr('business.doNotIncludePasswordsOrEmail')
                            "
                            :maxlength="64"
                        />
                    </label>
                </fieldset>
            </template>
            <template v-else>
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
            <template
                v-if="
                    smtp
                        ? can('edit')
                        : !other && state.pending && state.enabled
                "
            >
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
                    :disabled="
                        !password ||
                        (smtp ? !reason.trim() : !email || code.length !== 8)
                    "
                    @click="submit(smtp ? 'edit' : 'verify')"
                >
                    {{
                        smtp
                            ? tr('business.saveMailSettings')
                            : tr('business.confirm')
                    }}
                </Button>
            </template>
            <div v-if="smtp && can('test')" class="grid gap-3 border-t pt-4">
                <label>
                    {{ tr('business.testRecipient') }}
                    <Input
                        type="email"
                        v-model:value.trim="email"
                        :placeholder="tr('business.sendUsingSavedSMTPSettings')"
                    />
                </label>
                <Button
                    class="justify-self-start"
                    :disabled="busy || dirty || !email || !state.settings"
                    @click="submit('test')"
                >
                    {{ tr('business.sendTestEmail') }}
                </Button>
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
</style>
