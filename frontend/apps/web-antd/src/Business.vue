<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';

import { Page } from '@vben/common-ui';
import { $t as tr } from '@vben/locales';

import Blacklist from './Blacklist.vue';
import BlockPolicy from './BlockPolicy.vue';
import BrandSettings from './BrandSettings.vue';
import MailCenter from './MailCenter.vue';
import Management from './Management.vue';
import Operations from './Operations.vue';
import { panel } from './panel';
import { type PlatformTarget, providePlatform } from './platform';
import Security from './Security.vue';
import SecuritySettings from './SecuritySettings.vue';
import {
    allowedSecurity,
    me,
    modulesAllowed,
    permissions,
    refresh,
    signedOut,
    username,
} from './session';
const props = defineProps<{ scope?: string; target?: PlatformTarget }>();
const api = providePlatform(props.target, props.scope);
const captcha = props.target?.captcha ?? panel.login_captcha;
const protection = computed(
    () =>
        panel.id === 'admin' &&
        permissions.value.some(
            (key) =>
                key.startsWith('admin.manage.protection.') &&
                key.endsWith('.read') &&
                (!props.target ||
                    key ===
                        'admin.manage.protection.' + props.target.id + '.read'),
        ),
);
const accessTab = (key: string) =>
    (key === 'security' && protection.value) ||
    permissions.value.includes(panel.id + '.manage.' + key + '.read');
const lastSetting = history.state?.vmaSetting;
const setting = ref(
    ['brand', 'security', 'smtp'].includes(lastSetting) &&
        accessTab(lastSetting)
        ? lastSetting
        : 'general',
);
function selectSetting(key: string) {
    setting.value = key;
    history.replaceState({ ...history.state, vmaSetting: key }, '');
}
const route = useRoute();
const section = computed(
    () => modulesAllowed.value.find((m) => m.id === route.meta.module)?.id,
);
const tab = computed(
    () => allowedSecurity.value.find((m) => m.id === route.meta.module)?.id,
);
function saved(value: string) {
    if (me.value && (!props.target || props.target.id === panel.id))
        me.value.welcome = value;
}
</script>
<template>
    <Page v-if="me">
        <div
            v-if="section === 'settings'"
            class="flex flex-wrap gap-5 border-b mb-4"
        >
            <button
                v-for="t in [
                    { key: 'general', name: tr('business.generalSettings') },
                    { key: 'brand', name: tr('business.brandSettings') },
                    ...(captcha || protection
                        ? [
                              {
                                  key: 'security',
                                  name: tr('business.securitySettings'),
                              },
                          ]
                        : []),
                    { key: 'smtp', name: tr('business.smtpSettings') },
                ].filter((t) => t.key === 'general' || accessTab(t.key))"
                :key="t.key"
                class="py-3"
                :class="
                    setting === t.key
                        ? 'border-b-2 border-primary text-primary'
                        : ''
                "
                @click="selectSetting(t.key)"
            >
                {{ t.name }}
            </button>
        </div>
        <div
            v-if="
                section === 'settings' &&
                setting === 'security' &&
                accessTab('security')
            "
            class="grid min-w-0 gap-4"
        >
            <SecuritySettings
                v-if="
                    captcha &&
                    permissions.includes(`${me.panel}.manage.security.read`)
                "
            />
            <BlockPolicy v-if="protection" />
        </div>
        <BrandSettings
            v-else-if="
                section === 'settings' &&
                setting === 'brand' &&
                permissions.includes(`${me.panel}.manage.brand.read`)
            "
        />
        <MailCenter
            v-else-if="
                section === 'settings' &&
                setting === 'smtp' &&
                permissions.includes(`${me.panel}.manage.smtp.read`)
            "
            smtp
        />
        <Blacklist v-else-if="route.meta.module === 'blacklist'" />
        <Security
            v-else-if="tab"
            :key="route.path"
            :source="
                typeof route.meta.logSource === 'string'
                    ? route.meta.logSource
                    : undefined
            "
            :log-title="String(route.meta.title)"
            :tab="tab"
            :api="api"
            :username="username"
            :all-devices="
                permissions.includes(`${me.panel}.manage.devices.read`)
            "
            @signed-out="signedOut"
        />
        <Operations
            v-else-if="section === 'settings'"
            :key="section"
            :resource="section"
            :panel="me.panel"
            :grants="permissions"
            :api="api"
            @saved="saved"
        />
        <Management
            :target-panel="target?.id"
            v-else-if="section"
            :key="section"
            :resource="section"
            :panel="me.panel"
            :grants="permissions"
            :api="api"
            @changed="refresh"
        />
    </Page>
</template>
