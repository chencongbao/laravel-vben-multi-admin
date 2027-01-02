<script setup lang="ts">
import { LockKeyhole, UserRoundPen } from '@vben/icons';
import {
    AuthenticationColorToggle,
    BasicLayout,
    UserDropdown,
} from '@vben/layouts';
import { $t } from '@vben/locales';
import { preferences } from '@vben/preferences';

import { Alert, message } from 'ant-design-vue';

import { loginName } from './loginLocale';
import { logo, panel } from './panel';
import { home, profilePath, router } from './router';
import { error, limited, lockScreen, logout, me, username } from './session';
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
                :menus="
                    !limited && panel.modules?.profile === false
                        ? []
                        : [
                              {
                                  text: $t('menu.profile'),
                                  icon: UserRoundPen,
                                  handler: () => router.push(profilePath),
                              },
                          ]
                "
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
</template>
<style scoped>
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
