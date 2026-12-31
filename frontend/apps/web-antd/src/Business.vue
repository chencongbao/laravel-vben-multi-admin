<script setup lang="ts">
import BrandSettings from "./BrandSettings.vue";
import MailCenter from "./MailCenter.vue";
import { ref, computed } from "vue";
import { useRoute } from "vue-router";
import { Page } from "@vben/common-ui";
import Management from "./Management.vue";
import Operations from "./Operations.vue";
import Security from "./Security.vue";
import {
    me,
    username,
    api,
    permissions,
    allowedSecurity,
    modulesAllowed,
    refresh,
    signedOut,
} from "./session";
const setting = ref("general");
const route = useRoute();
const section = computed(() => modulesAllowed.value.find((m) => m.id === route.meta.module)?.id);
const tab = computed(() => allowedSecurity.value.find((m) => m.id === route.meta.module)?.id);
function saved(value: string) {
    if (me.value) me.value.welcome = value;
}
</script>
<template>
    <Page v-if="me">
        <div v-if="section === 'settings'" class="flex flex-wrap gap-5 border-b mb-4">
            <button
                v-for="t in [
                    { key: 'general', name: '常规设置' },
                    { key: 'brand', name: '品牌设置' },
                    { key: 'smtp', name: 'SMTP 邮件服务' },
                ].filter(
                    (t) =>
                        t.key === 'general' ||
                        permissions.includes(me!.panel + '.manage.' + t.key + '.read'),
                )"
                :key="t.key"
                class="py-3"
                :class="setting === t.key ? 'border-b-2 border-primary text-primary' : ''"
                @click="setting = t.key"
            >
                {{ t.name }}
            </button>
        </div>
        <BrandSettings
            v-if="
                section === 'settings' &&
                setting === 'brand' &&
                permissions.includes(me.panel + '.manage.brand.read')
            "
        />
        <MailCenter
            v-else-if="
                section === 'settings' &&
                setting === 'smtp' &&
                permissions.includes(me.panel + '.manage.smtp.read')
            "
            smtp
        />
        <Security
            v-else-if="tab"
            :key="tab"
            :tab="tab"
            :api="api"
            :username="username"
            :all-devices="permissions.includes(me.panel + '.manage.devices.read')"
            @signed-out="signedOut"
        />
        <Operations
            v-else-if="section === 'settings' || section === 'dictionary'"
            :key="section"
            :resource="section"
            :panel="me.panel"
            :grants="permissions"
            :api="api"
            @saved="saved"
        />
        <Management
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
