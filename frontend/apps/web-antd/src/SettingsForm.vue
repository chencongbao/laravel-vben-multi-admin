<script setup lang="ts">
import { computed, ref } from 'vue';

import { z } from '@vben/common-ui';
import { $t as tr } from '@vben/locales';

import { Input } from 'ant-design-vue';

import SettingsField from './components/settings/SettingsField.vue';
import SettingsFooter from './components/settings/SettingsFooter.vue';
const props = defineProps<{ busy: boolean; welcome: string }>();
const emit = defineEmits<{
    save: [welcome: string];
}>();
const welcome = ref(props.welcome);
const error = ref('');
const rule = computed(() =>
    z
        .string()
        .trim()
        .min(1, tr('business.required'))
        .max(64, tr('business.tooLong'))
        .regex(
            /^[\p{L}\p{N} _.\-]+$/u,
            tr('business.useLettersDigitsSpacesOr'),
        ),
);
function submit() {
    if (props.busy) return;
    const result = rule.value.safeParse(welcome.value);
    error.value = result.success
        ? ''
        : (result.error.issues[0]?.message ?? tr('business.required'));
    if (result.success) emit('save', result.data);
}
</script>
<template>
    <form class="grid min-w-0 gap-[18px]" @submit.prevent="submit">
        <SettingsField
            required
            :label="tr('business.dashboardWelcomeMessage')"
            :hint="tr('business.helpWelcome')"
        >
            <Input
                v-model:value="welcome"
                required
                :maxlength="64"
                :disabled="busy"
            />
        </SettingsField>
        <p v-if="error" role="alert" class="text-destructive">{{ error }}</p>
        <SettingsFooter submit :busy="busy">
            {{ tr('business.saveSettings') }}
        </SettingsFooter>
    </form>
</template>
