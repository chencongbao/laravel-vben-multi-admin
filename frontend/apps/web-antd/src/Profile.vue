<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';

import { Page } from '@vben/common-ui';
import {
    LockKeyhole,
    MailCheck,
    PanelLeft,
    SquareCheckBig,
    UserRoundPen,
} from '@vben/icons';
import { $t as tr } from '@vben/locales';

import { Alert, Button, Input, InputPassword } from 'ant-design-vue';

import { loginName } from './loginLocale';
import MailCenter from './MailCenter.vue';
import { panel } from './panel';
import Security from './Security.vue';
import { api, limited, signedOut, username } from './session';
const sections = computed(() =>
    (
        [
            {
                id: 'password',
                name: tr('business.changePassword'),
                icon: LockKeyhole,
            },
            {
                id: 'email',
                name: tr('business.manageEmailText'),
                icon: MailCheck,
            },
            {
                id: 'security',
                name: tr('business.googleTwoFactorAuthentication'),
                icon: SquareCheckBig,
            },
            { id: 'devices', name: tr('business.devices'), icon: PanelLeft },
        ] as const
    ).filter(
        (s) =>
            (s.id !== 'devices' || panel.modules?.devices !== false) &&
            (s.id !== 'security' ||
                limited.value ||
                panel.modules?.google_auth !== false),
    ),
);
const tab = ref<(typeof sections.value)[number]['id']>(
    limited.value
        ? 'security'
        : (sections.value.find((s) => s.id === history.state?.vmaProfile)?.id ??
              'password'),
);
watch(tab, (v) =>
    history.replaceState({ ...history.state, vmaProfile: v }, ''),
);
const status = ref<{ enabled: boolean; revision: number }>();
const busy = ref(false);
const error = ref('');
const next = ref('');
const old = ref('');
const otp = ref('');
const repeat = ref('');
async function init() {
    old.value = next.value = repeat.value = otp.value = error.value = '';
    status.value = undefined;
    if (tab.value !== 'password') return;
    try {
        status.value = await api('security/status');
    } catch (error_) {
        error.value = (error_ as Error).message;
    }
}
onMounted(init);
watch(tab, init);
async function change() {
    if (!status.value || busy.value) return;
    if (!/^[\u0021-\u007E]{14,64}$/.test(next.value))
        return (error.value = tr('business.use1464ASCIICharactersWithout'));
    if (next.value === old.value)
        return (error.value = tr('business.chooseADifferentPassword'));
    if (next.value !== repeat.value)
        return (error.value = tr('business.passwordsDoNotMatch'));
    busy.value = true;
    try {
        await api('security/password', {
            username: username.value,
            password: old.value,
            new_password: next.value,
            new_password_confirmation: repeat.value,
            revision: status.value.revision,
            ...(status.value.enabled ? { otp: otp.value } : {}),
        });
        signedOut(tr('business.passwordChangedSignInAgainOn'));
    } catch (error_) {
        error.value = (error_ as Error).message;
        otp.value = '';
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <Page>
        <div class="grid items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)]">
            <aside class="card-box p-3">
                <div
                    class="mb-3 flex items-center gap-3 border-b px-3 pb-5 pt-3"
                >
                    <UserRoundPen
                        class="size-10 rounded-full bg-primary/10 p-2 text-primary"
                    />
                    <div class="min-w-0">
                        <div class="truncate text-base font-semibold">
                            {{ username }}
                        </div>
                        <div class="text-muted-foreground text-xs">
                            {{ loginName }}
                        </div>
                    </div>
                </div>
                <nav
                    :aria-label="tr('business.personalSettings')"
                    class="grid grid-cols-2 gap-1 lg:grid-cols-1"
                >
                    <button
                        v-for="s in sections.filter(
                            (s) => !limited || s.id === 'security',
                        )"
                        :key="s.id"
                        :disabled="busy"
                        :aria-pressed="tab === s.id"
                        class="flex items-center gap-3 rounded-md px-3 py-3 text-left"
                        :class="
                            tab === s.id
                                ? 'bg-primary/10 text-primary font-medium'
                                : 'hover:bg-accent'
                        "
                        @click="tab = s.id"
                    >
                        <component :is="s.icon" class="size-4" />
                        {{ s.name }}
                    </button>
                </nav>
            </aside>
            <div class="min-w-0">
                <section v-if="tab === 'password'" class="card-box p-6">
                    <h2 class="text-lg font-semibold">
                        {{ tr('business.changePassword') }}
                    </h2>
                    <p class="text-muted-foreground mb-6 mt-2">
                        {{ tr('business.changingYourPasswordSignsYouOut') }}
                    </p>
                    <form class="grid max-w-md gap-5" @submit.prevent="change">
                        <input
                            type="hidden"
                            autocomplete="username"
                            :value="username"
                        />
                        <label>
                            {{ tr('business.currentPassword') }}
                            <InputPassword
                                v-model:value="old"
                                required
                                autocomplete="current-password"
                                :placeholder="
                                    tr('business.enterCurrentPassword')
                                "
                            />
                        </label>
                        <label>
                            {{ tr('business.newPassword') }}
                            <InputPassword
                                v-model:value="next"
                                required
                                autocomplete="new-password"
                                :placeholder="
                                    tr('business.hint1464ASCIILettersDigitsOr')
                                "
                            />
                        </label>
                        <label>
                            {{ tr('business.confirmNewPassword') }}
                            <InputPassword
                                v-model:value="repeat"
                                required
                                autocomplete="new-password"
                                :placeholder="tr('business.repeatNewPassword')"
                            />
                        </label>
                        <label v-if="status?.enabled">
                            {{ tr('business.googleAuthenticatorCode') }}
                            <Input
                                v-model:value="otp"
                                required
                                autocomplete="one-time-code"
                                :maxlength="6"
                                :placeholder="
                                    tr('business.enterAFreshSixDigitCode')
                                "
                            />
                        </label>
                        <Alert
                            v-if="error"
                            type="error"
                            show-icon
                            :message="error"
                        />
                        <Button
                            class="justify-self-start"
                            type="primary"
                            html-type="submit"
                            :loading="busy"
                            :disabled="!status"
                        >
                            {{ tr('business.savePassword') }}
                        </Button>
                    </form>
                </section>
                <MailCenter v-else-if="tab === 'email'" />
                <Security
                    v-else
                    :key="tab"
                    :tab="tab"
                    :username="username"
                    :api="api"
                    :all-devices="false"
                    @signed-out="signedOut"
                />
            </div>
        </div>
    </Page>
</template>
<style scoped>
label {
    display: grid;
    gap: 8px;
}

:deep(.security) {
    margin-top: 0;
}
</style>
