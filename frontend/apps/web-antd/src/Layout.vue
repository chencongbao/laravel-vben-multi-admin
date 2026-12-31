<script setup lang="ts">
import { BasicLayout, UserDropdown } from "@vben/layouts";
import { Alert } from "ant-design-vue";
import { panel, logo } from "./panel";
import { username, me, logout, error } from "./session";
import { UserRoundPen } from "@vben/icons";
import { router, home, profilePath } from "./router";
</script>
<template>
    <BasicLayout v-if="me" @click-logo="router.push(home)" @clear-preferences-and-logout="logout">
        <template #user-dropdown
            ><span class="text-sm">{{ username }}</span
            ><UserDropdown
                :menus="[
                    {
                        text: '个人中心',
                        icon: UserRoundPen,
                        handler: () => router.push(profilePath),
                    },
                ]"
                :avatar="logo"
                :text="username"
                :description="panel.name"
                trigger="click"
                @logout="logout"
                @clear-preferences-and-logout="logout"
        /></template>
        <template #extra
            ><Alert v-if="error" class="fixed right-4 top-16 z-50" type="error" :message="error"
        /></template>
    </BasicLayout>
</template>
