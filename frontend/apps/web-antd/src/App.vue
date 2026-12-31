<script setup lang="ts">
import ScreenLock from "./ScreenLock.vue";
import { locked } from "./session";
import { ConfigProvider, theme } from "ant-design-vue";
import enUS from "ant-design-vue/es/locale/en_US";
import zhCN from "ant-design-vue/es/locale/zh_CN";
import { preferences, usePreferences } from "@vben/preferences";
const { isDark, locale } = usePreferences();
</script>
<template>
    <ConfigProvider
        :locale="locale === 'en-US' ? enUS : zhCN"
        :theme="{
            algorithm: isDark ? theme.darkAlgorithm : theme.defaultAlgorithm,
            token: { colorPrimary: preferences.theme.colorPrimary },
        }"
        ><ScreenLock v-if="locked" /><RouterView v-else
    /></ConfigProvider>
</template>
