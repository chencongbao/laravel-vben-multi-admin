<script setup lang="ts">
import { preferences, usePreferences } from '@vben/preferences';

import { ConfigProvider, theme } from 'ant-design-vue';

import { componentLocale } from './languages';
import ScreenLock from './ScreenLock.vue';
import { locked } from './session';
const { isDark } = usePreferences();
</script>
<template>
    <ConfigProvider
        :locale="componentLocale"
        :theme="{
            algorithm: isDark ? theme.darkAlgorithm : theme.defaultAlgorithm,
            token: { colorPrimary: preferences.theme.colorPrimary },
        }"
    >
        <ScreenLock v-if="locked" />
        <RouterView v-else />
    </ConfigProvider>
</template>
