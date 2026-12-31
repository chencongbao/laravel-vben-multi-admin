<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { Alert, Button, Input, InputPassword, Select, Switch, Tag } from "ant-design-vue";
import { api, username, permissions, me } from "./session";
type Config = {
    host: string;
    port: number;
    username: string;
    from: string;
    name: string;
    enabled: boolean;
};
type Snapshot = {
    version: string;
    settings?: Config | null;
    email?: string;
    pending?: string;
    enabled: boolean;
};
const props = defineProps<{ smtp?: boolean; target?: number; label?: string }>();
const emit = defineEmits<{ changed: [] }>();
const other = computed(
    () => props.target !== undefined && String(props.target) !== me.value?.account,
);
const can = (verb: string) => permissions.value.includes(me.value?.panel + ".manage.smtp." + verb);
const base = props.smtp ? "manage/smtp/" : "manage/mailbox/";
const state = ref<Snapshot>(),
    busy = ref(false),
    notice = ref(""),
    error = ref("");
const config = ref<Config>({
    host: "",
    port: 465,
    username: "",
    from: "",
    name: "",
    enabled: false,
});
const password = ref(""),
    otp = ref(""),
    secret = ref(""),
    email = ref(""),
    code = ref(""),
    reason = ref("");
const dirty = computed(
    () => !!secret.value || JSON.stringify(config.value) !== JSON.stringify(state.value?.settings),
);
async function load() {
    state.value = undefined;
    try {
        const data = await api<Snapshot>(base + "read");
        state.value = data;
        if (data.settings) config.value = { ...data.settings };
    } catch (e) {
        error.value = (e as Error).message;
    }
}
async function submit(action: "edit" | "test" | "send" | "verify") {
    if (!state.value || busy.value) return;
    busy.value = true;
    notice.value = error.value = "";
    const proof = {
        login: username.value,
        password: password.value,
        ...(otp.value ? { otp: otp.value } : {}),
    };
    const values =
        action === "edit"
            ? { ...config.value, ...proof, ...(secret.value ? { secret: secret.value } : {}) }
            : action === "verify"
              ? { email: email.value, code: code.value, ...proof }
              : { email: email.value, ...(other.value ? { id: props.target } : {}) };
    try {
        await api(base + action, {
            ...values,
            version: state.value.version,
            reason:
                action === "edit"
                    ? reason.value
                    : (
                          {
                              send: "发送邮箱绑定验证码",
                              verify: "本人确认绑定邮箱",
                              test: "测试邮件服务",
                          } as const
                      )[action],
        });
        notice.value = {
            edit: "邮件配置已保存",
            test: "SMTP 服务器已接受测试邮件，请检查收件箱。",
            send: other.value
                ? "请用户本人登录，在个人中心完成邮箱验证。"
                : "验证码已提交至邮件服务器，10 分钟内有效。",
            verify: "邮箱已验证，可用于找回密码。",
        }[action];
        if (action === "verify") email.value = "";
        reason.value = "";
        emit("changed");
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        password.value = otp.value = secret.value = code.value = "";
        await load();
        busy.value = false;
    }
}
onMounted(load);
</script>
<template>
    <section class="card-box grid gap-4 p-5">
        <div class="flex items-center gap-3">
            <h2 class="text-lg font-semibold">
                {{ smtp ? "SMTP 邮件服务" : other ? "邀请绑定邮箱 · " + label : "邮箱绑定与验证" }}
            </h2>
            <Tag v-if="state" :color="state.enabled ? 'green' : 'default'">{{
                state.enabled ? "邮件服务已启用" : "邮件服务未启用"
            }}</Tag>
        </div>
        <Alert v-if="notice" type="success" :message="notice" show-icon />
        <Alert v-if="error" type="error" :message="error" show-icon />
        <template v-if="state">
            <template v-if="smtp">
                <p class="text-muted-foreground">
                    仅对当前后台和主体生效。可先关闭服务并保存配置，测试通过后再启用。
                </p>
                <fieldset :disabled="busy || !can('edit')" class="grid gap-4 md:grid-cols-2">
                    <label
                        >SMTP 服务器<Input
                            v-model:value.trim="config.host"
                            placeholder="smtp.example.com"
                            autocomplete="off"
                    /></label>
                    <label
                        >连接方式<Select
                            v-model:value="config.port"
                            :disabled="busy || !can('edit')"
                            :options="[
                                { label: 'TLS · 465', value: 465 },
                                { label: 'STARTTLS · 587', value: 587 },
                            ]"
                    /></label>
                    <label
                        >SMTP 账号<Input v-model:value="config.username" autocomplete="off"
                    /></label>
                    <label
                        >SMTP 密码或授权码<InputPassword
                            v-model:value="secret"
                            autocomplete="new-password"
                            :placeholder="
                                state.settings
                                    ? '留空保留原授权码，修改服务器或账号需重填'
                                    : '请输入授权码'
                            "
                    /></label>
                    <label>发件人邮箱<Input v-model:value.trim="config.from" type="email" /></label>
                    <label>发件人名称<Input v-model:value="config.name" :maxlength="64" /></label>
                    <div>
                        启用邮件服务
                        <Switch :disabled="busy || !can('edit')" v-model:checked="config.enabled" />
                    </div>
                    <label v-if="can('edit')"
                        >变更事由<Input
                            v-model:value="reason"
                            placeholder="请勿填写密码或邮箱"
                            :maxlength="64"
                    /></label>
                </fieldset>
            </template>
            <template v-else>
                <p v-if="!other">
                    当前邮箱　{{ state.email || "尚未绑定" }}
                    <Tag v-if="state.email" color="green">已验证</Tag>
                </p>
                <p v-if="!other && state.pending">
                    待验证　{{ state.pending }}，请核对完整地址后输入验证码。
                </p>
                <p v-if="!state.enabled" class="text-muted-foreground">
                    请先在系统设置中启用 SMTP 邮件服务。
                </p>
                <div v-else class="grid gap-3">
                    <label
                        >{{ other ? "用户邮箱" : "待绑定邮箱"
                        }}<Input
                            type="email"
                            v-model:value.trim="email"
                            placeholder="请输入完整邮箱地址"
                            autocomplete="off"
                    /></label>
                    <Button
                        class="justify-self-start"
                        :disabled="busy || !email"
                        @click="submit('send')"
                        >发送验证码</Button
                    >
                    <label v-if="!other && state.pending"
                        >邮箱验证码<Input
                            v-model:value.trim="code"
                            autocomplete="one-time-code"
                            :maxlength="8"
                            placeholder="8 位数字"
                    /></label>
                </div>
            </template>
            <template v-if="smtp ? can('edit') : !other && state.pending && state.enabled">
                <div class="grid gap-4 md:grid-cols-2">
                    <label
                        >当前登录密码<InputPassword
                            autocomplete="current-password"
                            v-model:value="password"
                            placeholder="确认本人身份"
                    /></label>
                    <label
                        >Google 动态验证码<Input
                            autocomplete="one-time-code"
                            v-model:value="otp"
                            :maxlength="6"
                            placeholder="已绑定时必填"
                    /></label>
                </div>
                <Button
                    type="primary"
                    class="justify-self-start"
                    :loading="busy"
                    :disabled="!password || (smtp ? !reason.trim() : !email || code.length !== 8)"
                    @click="submit(smtp ? 'edit' : 'verify')"
                    >{{ smtp ? "保存邮件配置" : "确认绑定" }}</Button
                >
            </template>
            <div v-if="smtp && can('test')" class="grid gap-3 border-t pt-4">
                <label
                    >测试收件邮箱<Input
                        type="email"
                        v-model:value.trim="email"
                        placeholder="使用已保存的 SMTP 配置发送"
                /></label>
                <Button
                    class="justify-self-start"
                    :disabled="busy || dirty || !email || !state.settings"
                    @click="submit('test')"
                    >发送测试邮件</Button
                >
            </div>
        </template>
    </section>
</template>
<style scoped>
label {
    display: grid;
    gap: 6px;
    min-width: 0;
}
section {
    margin-top: 12px;
    max-width: 960px;
}
fieldset {
    min-width: 0;
}
</style>
