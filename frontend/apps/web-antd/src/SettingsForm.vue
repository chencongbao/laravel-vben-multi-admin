<script setup lang="ts">
import { useVbenForm, VbenButton, z } from '@vben/common-ui';
import { $t as tr } from '@vben/locales';
const props = defineProps<{ busy: boolean; size: number; welcome: string }>();
const emit = defineEmits<{
    save: [welcome: string, size: number, reason: string];
}>();
import { computed, watch } from 'vue';
const schema = computed(() => {
    const text = z
        .string()
        .trim()
        .min(1, tr('business.required'))
        .max(64, tr('business.tooLong'))
        .regex(
            /^[\p{L}\p{N} _.\-]+$/u,
            tr('business.useLettersDigitsSpacesOr'),
        );
    return [
        {
            fieldName: 'welcome',
            component: 'VbenInput',
            label: tr('business.dashboardWelcomeMessage'),
            defaultValue: props.welcome,
            rules: text,
        },
        {
            fieldName: 'size',
            component: 'VbenSelect',
            label: tr('business.dictionaryPageSize'),
            defaultValue: String(props.size),
            componentProps: {
                options: ['10', '20', '50'].map((value) => ({
                    label: value + tr('business.records'),
                    value,
                })),
            },
            rules: z.enum(['10', '20', '50']),
        },
        {
            fieldName: 'reason',
            component: 'VbenInput',
            label: tr('business.reasonForChange'),
            componentProps: {
                placeholder: tr(
                    'business.explainTheChangeWithoutSensitiveData',
                ),
            },
            rules: text,
        },
    ];
});
const [Form, form] = useVbenForm({
    layout: 'vertical',
    showDefaultActions: false,
    wrapperClass: 'grid-cols-1',
    schema: schema.value,
});
watch(schema, (values) => form.updateSchema(values));
async function submit() {
    if (props.busy) return;
    const result = await form.validate();
    if (!result.valid) return;
    const values = await form.getValues();
    emit(
        'save',
        values.welcome.trim(),
        Number(values.size),
        values.reason.trim(),
    );
}
</script>
<template>
    <div class="max-w-lg">
        <Form />
        <VbenButton :disabled="busy" @click="submit">
            {{ tr('business.saveSettings') }}
        </VbenButton>
    </div>
</template>
