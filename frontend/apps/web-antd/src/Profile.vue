<script setup lang="ts">
import { ref, onMounted, watch } from "vue";
import { Page } from "@vben/common-ui";
import { LockKeyhole, MailCheck, SquareCheckBig, PanelLeft, UserRoundPen } from "@vben/icons";
import { Alert, Button, Input, InputPassword } from "ant-design-vue";
import { api, limited, username, signedOut } from "./session";
import { panel } from "./panel";
import Security from "./Security.vue";
import MailCenter from "./MailCenter.vue";
const sections = [
    { id: "password", name: "修改密码", icon: LockKeyhole },
    { id: "email", name: "邮箱绑定与换绑", icon: MailCheck },
    { id: "security", name: "Google 双重认证", icon: SquareCheckBig },
    { id: "devices", name: "设备管理", icon: PanelLeft },
] as const;
const tab = ref<(typeof sections)[number]["id"]>(limited.value ? "security" : "password");
const status = ref<{ enabled: boolean; revision: number }>();
const old = ref(""),
    next = ref(""),
    repeat = ref(""),
    otp = ref(""),
    error = ref(""),
    busy = ref(false);
async function init() {
    old.value = next.value = repeat.value = otp.value = error.value = "";
    status.value = undefined;
    if (tab.value !== "password") return;
    try {
        status.value = await api("security/status");
    } catch (e) {
        error.value = (e as Error).message;
    }
}
onMounted(init);
watch(tab, init);
async function change() {
    if (!status.value || busy.value) return;
    if (!/^[\x21-\x7e]{14,64}$/.test(next.value))
        return (error.value = "新密码需要 14 至 64 位，请使用英文字母、数字或半角符号，不含空格");
    if (next.value === old.value) return (error.value = "新密码与当前密码相同");
    if (next.value !== repeat.value) return (error.value = "两次输入的新密码不一致");
    busy.value = true;
    try {
        await api("security/password", {
            username: username.value,
            password: old.value,
            new_password: next.value,
            new_password_confirmation: repeat.value,
            revision: status.value.revision,
            ...(status.value.enabled ? { otp: otp.value } : {}),
        });
        signedOut("密码已修改，所有后台设备已退出，请重新登录");
    } catch (e) {
        error.value = (e as Error).message;
        otp.value = "";
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <Page>
        <div class="grid items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)]">
            <aside class="card-box p-3">
                <div class="mb-3 flex items-center gap-3 border-b px-3 pb-5 pt-3">
                    <UserRoundPen class="size-10 rounded-full bg-primary/10 p-2 text-primary" />
                    <div class="min-w-0">
                        <div class="truncate text-base font-semibold">{{ username }}</div>
                        <div class="text-muted-foreground text-xs">{{ panel.name }}</div>
                    </div>
                </div>
                <nav aria-label="个人设置" class="grid grid-cols-2 gap-1 lg:grid-cols-1">
                    <button
                        v-for="s in sections.filter((s) => !limited || s.id === 'security')"
                        :key="s.id"
                        :disabled="busy"
                        :aria-pressed="tab === s.id"
                        class="flex items-center gap-3 rounded-md px-3 py-3 text-left"
                        :class="
                            tab === s.id
                                ? 'bg-primary/10 text-primary font-medium'
                                : 'hover:bg-accent'
                        "
                        @click="tab = s.id"
                    >
                        <component :is="s.icon" class="size-4" />{{ s.name }}
                    </button>
                </nav>
            </aside>
            <div class="min-w-0">
                <section v-if="tab === 'password'" class="card-box p-6">
                    <h2 class="text-lg font-semibold">修改密码</h2>
                    <p class="text-muted-foreground mb-6 mt-2">
                        修改成功后，所有后台设备都需要重新登录。
                    </p>
                    <form class="grid max-w-md gap-5" @submit.prevent="change">
                        <input type="hidden" autocomplete="username" :value="username" />
                        <label
                            >当前密码<InputPassword
                                v-model:value="old"
                                required
                                autocomplete="current-password"
                                placeholder="请输入当前密码"
                        /></label>
                        <label
                            >新密码<InputPassword
                                v-model:value="next"
                                required
                                autocomplete="new-password"
                                placeholder="14 至 64 位英文字母、数字或半角符号"
                        /></label>
                        <label
                            >确认新密码<InputPassword
                                v-model:value="repeat"
                                required
                                autocomplete="new-password"
                                placeholder="再次输入新密码"
                        /></label>
                        <label v-if="status?.enabled"
                            >Google 动态验证码<Input
                                v-model:value="otp"
                                required
                                autocomplete="one-time-code"
                                :maxlength="6"
                                placeholder="请输入新的 6 位验证码"
                        /></label>
                        <Alert v-if="error" type="error" show-icon :message="error" />
                        <Button
                            class="justify-self-start"
                            type="primary"
                            html-type="submit"
                            :loading="busy"
                            :disabled="!status"
                            >保存新密码</Button
                        >
                    </form>
                </section>
                <MailCenter v-else-if="tab === 'email'" />
                <Security
                    v-else
                    :key="tab"
                    :tab="tab"
                    :username="username"
                    :api="api"
                    :all-devices="false"
                    @signed-out="signedOut"
                />
            </div>
        </div>
    </Page>
</template>
<style scoped>
label {
    display: grid;
    gap: 8px;
}
:deep(.security) {
    margin-top: 0;
}
</style>
