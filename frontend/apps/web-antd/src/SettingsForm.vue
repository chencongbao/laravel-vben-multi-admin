<script setup lang="ts">
import { useVbenForm, VbenButton, z } from "@vben/common-ui";
const props = defineProps<{ welcome: string; size: number; busy: boolean }>();
const emit = defineEmits<{ save: [welcome: string, size: number, reason: string] }>();
const text = z
    .string()
    .trim()
    .min(1, "请填写此项")
    .max(64)
    .regex(/^[\p{L}\p{N} _.\-]+$/u, "可输入文字、数字、空格和 _ . -");
const [Form, form] = useVbenForm({
    layout: "vertical",
    showDefaultActions: false,
    wrapperClass: "grid-cols-1",
    schema: [
        {
            fieldName: "welcome",
            component: "VbenInput",
            label: "工作台欢迎语",
            defaultValue: props.welcome,
            rules: text,
        },
        {
            fieldName: "size",
            component: "VbenSelect",
            label: "字典每页条数",
            defaultValue: String(props.size),
            componentProps: {
                options: ["10", "20", "50"].map((value) => ({ label: value + " 条", value })),
            },
            rules: z.enum(["10", "20", "50"]),
        },
        {
            fieldName: "reason",
            component: "VbenInput",
            label: "修改原因",
            componentProps: { placeholder: "填写变更原因，请勿包含敏感信息" },
            rules: text,
        },
    ],
});
async function submit() {
    if (props.busy || !(await form.validate()).valid) return;
    const values = await form.getValues();
    emit("save", values.welcome.trim(), Number(values.size), values.reason.trim());
}
</script>
<template>
    <div class="max-w-lg">
        <Form /><VbenButton :disabled="busy" @click="submit">保存设置</VbenButton>
    </div>
</template>
