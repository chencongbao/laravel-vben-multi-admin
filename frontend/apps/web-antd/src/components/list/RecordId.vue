<script setup lang="ts">
import { Input } from "ant-design-vue";
import { $t } from "@vben/locales";
import ListField from "./ListField.vue";
const value = defineModel<string>({ required: true });
</script>
<template>
    <ListField :label="$t('business.recordId')"
        ><Input
            v-model:value="value"
            allow-clear
            :maxlength="255"
            :placeholder="$t('business.recordId')"
    /></ListField>
</template>
