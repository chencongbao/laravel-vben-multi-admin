<script setup lang="ts">
import type { Item, Resource, Verb } from './types';

import { $t } from '@vben/locales';

import { Input, InputNumber, InputPassword, Switch } from 'ant-design-vue';
defineProps<{
    editing?: Item;
    nameLabel: string;
    op?: Verb;
    reordered: boolean;
    resource: Resource;
    title: string;
}>();
const active = defineModel<boolean>('active', { required: true });
const code = defineModel<string>('code', { required: true });
const password = defineModel<string>('password', { required: true });
const label = defineModel<string>('label', { required: true });
const whiteIp = defineModel<string>('whiteIp', { required: true });
const position = defineModel<number>('position', { required: true });
</script>
<template>
    <label v-if="op === 'create'">
        {{
            resource === 'users'
                ? $t('business.username')
                : $t('business.roleCode')
        }}
        <Input
            required
            v-model:value="code"
            :maxlength="48"
            :placeholder="
                resource === 'users'
                    ? $t('business.atLeast3LettersDigitsOr')
                    : $t('business.startWithALowercaseLetterAt')
            "
        />
    </label>
    <label v-if="!editing?.ip_only">
        {{
            resource === 'menus'
                ? $t('menu.key')
                : resource === 'permissions' && label.startsWith('permission.')
                  ? $t('business.permissionKey')
                  : nameLabel
        }}
        <Input
            :disabled="editing?.ip_only"
            v-model:value="label"
            required
            :maxlength="64"
        />
    </label>
    <label
        v-if="
            resource === 'users' &&
            (op === 'create' || editing?.login_white_ip !== undefined)
        "
    >
        {{ $t('business.loginWhiteIp') }}
        <Input.TextArea
            v-model:value="whiteIp"
            :rows="4"
            :maxlength="4096"
            placeholder="192.0.2.10&#10;2001:db8::/64"
        />
        <small>{{ $t('business.ipHelp') }}</small>
    </label>
    <label v-if="op === 'create' && resource === 'users'">
        {{ $t('business.initialPassword') }}
        <InputPassword
            v-model:value="password"
            autocomplete="new-password"
            required
            :maxlength="64"
            :placeholder="$t('business.hint1464ASCIICharacters')"
        />
    </label>
    <label v-if="resource === 'menus'">
        {{ $t('business.displayOrder') }}
        <InputNumber
            :disabled="!!reordered"
            v-model:value="position"
            :min="0"
            :max="9999"
            :precision="0"
        />
    </label>
    <label v-if="op === 'edit' && !editing?.ip_only">
        {{
            resource === 'menus'
                ? $t('business.showMenu')
                : $t('business.enableItem') + title
        }}
        <Switch :disabled="editing?.ip_only" v-model:checked="active" />
    </label>
</template>
<style scoped>
label {
    display: grid;
    gap: 10px;
}

label > :last-child {
    width: 100%;
}

label > .ant-switch {
    width: 44px;
}
</style>
