<script setup lang="ts">
import { computed, defineAsyncComponent, ref, watch } from 'vue';

import { LockKeyhole, MailCheck } from '@vben/icons';
import {
    AuthenticationColorToggle,
    BasicLayout,
    UserDropdown,
} from '@vben/layouts';
import { $t } from '@vben/locales';
import { preferences } from '@vben/preferences';

import { Alert, message } from 'ant-design-vue';

import AppModal from './components/AppModal.vue';
import { loginName } from './loginLocale';
import { logo, panel } from './panel';
import { home, router } from './router';
import {
    error,
    limited,
    locked,
    lockScreen,
    logout,
    me,
    username,
} from './session';
const PasswordForm = defineAsyncComponent(() => import('./PasswordForm.vue'));
const MailCenter = defineAsyncComponent(() => import('./MailCenter.vue'));
const form = ref<{ submitting: boolean }>();
const active = ref('');
const accountMenus = computed(() =>
    limited.value || panel.modules?.profile === false
        ? []
        : [
              {
                  id: 'password',
                  text: $t('business.changePassword'),
                  icon: LockKeyhole,
                  handler: () => {
                      active.value = 'password';
                  },
              },
              {
                  id: 'email',
                  text: $t('business.email'),
                  icon: MailCheck,
                  handler: () => {
                      active.value = 'email';
                  },
              },
          ],
);
const current = computed(() =>
    accountMenus.value.find((item) => item.id === active.value),
);
watch([locked, username], () => {
    active.value = '';
});
async function lock() {
    try {
        await lockScreen();
    } catch (error_) {
        message.error((error_ as Error).message);
    }
}
</script>
<template>
    <BasicLayout
        v-if="me"
        @click-logo="router.push(home)"
        @clear-preferences-and-logout="logout"
    >
        <template #header-right-115>
            <AuthenticationColorToggle
                v-if="!preferences.app.isMobile"
                class="mr-1 rounded-3xl hover:bg-accent"
            />
        </template>
        <template #user-dropdown>
            <div
                v-if="!preferences.app.isMobile"
                class="flex items-center gap-1 mr-1"
            >
                <button
                    type="button"
                    class="tool"
                    :title="$t('access.lock')"
                    @click="lock"
                >
                    <LockKeyhole class="size-4" />
                </button>
            </div>
            <UserDropdown
                :menus="accountMenus"
                :avatar="logo"
                :text="username"
                :description="loginName"
                trigger="click"
                @logout="logout"
                @clear-preferences-and-logout="logout"
            />
        </template>
        <template #extra>
            <Alert
                v-if="error"
                class="fixed right-4 top-16 z-50"
                type="error"
                :message="error"
            />
        </template>
    </BasicLayout>
    <AppModal
        v-if="me && current && !locked"
        :key="current.id"
        open
        :title="current.text"
        :loading="form?.submitting"
        :footer="false"
        @close="active = ''"
    >
        <PasswordForm ref="form" v-if="current.id === 'password'" />
        <div v-else class="account-mail"><MailCenter ref="form" /></div>
    </AppModal>
</template>
<style scoped>
.account-mail :deep(.card-box) {
    padding: 0;
    border: none;
    box-shadow: none;
}

.tool {
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    border-radius: 6px;
}

.tool:hover,
.tool:focus-visible {
    background: hsl(var(--accent));
}
</style>
