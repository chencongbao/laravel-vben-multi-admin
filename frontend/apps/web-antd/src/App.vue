<script setup lang="ts">
import { computed, ref } from "vue";
import { Page, VbenButton } from "@vben/common-ui";
import { Input, InputPassword, Alert } from "ant-design-vue";
type Panel = { name: string; path: string; api: string; color: string };
const panels = Object.values(
    import.meta.glob<Panel>("./panels/*/index.ts", { eager: true, import: "default" }),
);
const defaultPanel = panels[0];
if (!defaultPanel) throw new Error("请配置至少一个后台");
const path = ref(location.pathname);
const panel = computed(
    () =>
        panels.find((p) => path.value === p.path || path.value.startsWith(p.path + "/")) ??
        defaultPanel!,
);
const username = ref(""),
    password = ref(""),
    error = ref(""),
    pending = ref(false);
const me = ref<{ account: string; name: string }>();
const menus = ref<{ title: string; path: string }[]>([]);
const permissions = ref<string[]>([]);
let token = "";
function navigate(url: string) {
    history.pushState(null, "", url);
    path.value = url;
    error.value = "";
    password.value = "";
    document.title = panel.value.name;
}
window.addEventListener("popstate", () => location.reload());
document.title = panel.value.name;
async function api<T>(endpoint: string, body?: object): Promise<T> {
    const res = await fetch(panel.value.api + "/" + endpoint, {
        method: body ? "POST" : "GET",
        credentials: "omit",
        redirect: "error",
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            ...(token ? { Authorization: "Bearer " + token } : {}),
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    if (!res.ok)
        throw new Error(
            res.status === 401 ? "账号、密码或后台入口不匹配" : "请求未完成，请检查服务状态",
        );
    return res.json();
}
async function login() {
    if (pending.value) return;
    pending.value = true;
    error.value = "";
    try {
        token = (
            await api<{ token: string }>("login", {
                username: username.value,
                password: password.value,
            })
        ).token;
        const info = await api<{ name: string; account: string; path: string }>("me");
        if (info.path !== panel.value.path) throw new Error("入口配置不一致");
        menus.value = await api("menus");
        permissions.value = await api("permissions");
        me.value = info;
        navigate(info.path);
    } catch (e) {
        if (token) await api("logout", {}).catch(() => {});
        token = "";
        error.value = e instanceof Error ? e.message : "登录失败";
    } finally {
        pending.value = false;
        password.value = "";
    }
}
async function logout() {
    pending.value = true;
    try {
        await api("logout", {});
    } catch {
        error.value = "会话撤销失败，请重试";
        return;
    } finally {
        pending.value = false;
    }
    me.value = undefined;
    token = "";
    username.value = "";
    menus.value = [];
    permissions.value = [];
    navigate(panel.value.path);
}
</script>
<template>
    <main :style="{ '--accent': panel.color }">
        <section v-if="!me" class="login">
            <aside>
                <b>VBEN / MULTI ADMIN</b>
                <div>
                    <span>工作空间</span>
                    <h1>{{ panel.name }}</h1>
                </div>
                <nav>
                    <button
                        v-for="p in panels"
                        :key="p.path"
                        :disabled="pending"
                        :class="{ active: p.path === panel.path }"
                        @click="navigate(p.path)"
                    >
                        {{ p.name }}
                    </button>
                </nav>
            </aside>
            <form @submit.prevent="login">
                <h2>登录{{ panel.name }}</h2>
                <label
                    >账号<Input
                        v-model:value="username"
                        size="large"
                        autocomplete="username"
                        required
                /></label>
                <label
                    >密码<InputPassword
                        v-model:value="password"
                        size="large"
                        autocomplete="current-password"
                        required
                /></label>
                <Alert v-if="error" type="error" :message="error" />
                <VbenButton
                    type="submit"
                    :loading="pending"
                    :style="{ background: panel.color, color: 'white' }"
                    >登录</VbenButton
                >
            </form>
        </section>
        <section v-else class="workspace">
            <header>
                <strong>{{ me.name }}</strong
                ><VbenButton :loading="pending" @click="logout">退出登录</VbenButton>
            </header>
            <Alert v-if="error" type="error" :message="error" />
            <Page :title="menus.find((m) => m.path === path)?.title ?? '工作台'">
                <nav>
                    <button
                        v-for="item in menus"
                        :key="item.path"
                        :class="{ active: path === item.path }"
                        @click="navigate(item.path)"
                    >
                        {{ item.title }}
                    </button>
                </nav>
                <article>
                    <h2>当前访问权限</h2>
                    <p>账号 #{{ me.account }}</p>
                    <p v-if="!permissions.length">尚未分配权限</p>
                    <code v-for="key in permissions" :key="key">{{ key }}</code>
                </article>
            </Page>
        </section>
    </main>
</template>
<style scoped>
main {
    min-height: 100vh;
    background: #f3f6fb;
    color: #172439;
    display: grid;
    place-items: center;
    padding: 24px;
}
.login {
    width: min(890px, 100%);
    display: grid;
    grid-template-columns: 1fr 1fr;
    background: white;
    overflow: hidden;
    border-radius: 20px;
    box-shadow: 0 18px 60px #1d325014;
}
aside,
form {
    padding: clamp(24px, 5vw, 60px);
    display: flex;
    flex-direction: column;
    gap: 24px;
    justify-content: center;
}
aside {
    justify-content: space-between;
    min-height: 470px;
    background: linear-gradient(140deg, var(--accent), #132342);
    color: white;
}
b {
    font-size: 12px;
    letter-spacing: 2px;
}
h1 {
    font-size: 36px;
    font-weight: 600;
}
h2 {
    font-size: 22px;
    font-weight: 600;
}
nav,
header {
    display: flex;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
}
button {
    cursor: pointer;
    padding: 9px 14px;
    border-radius: 8px;
}
nav button {
    border: 1px solid #bbc7da70;
}
.active {
    background: white;
    color: var(--accent);
}
label {
    display: grid;
    gap: 8px;
}
.workspace {
    width: min(1080px, 100%);
    align-self: start;
}
header,
article {
    padding: 24px;
    background: white;
    border-radius: 14px;
    justify-content: space-between;
}
article {
    margin-top: 18px;
}
p,
code {
    display: block;
    margin-top: 12px;
}
@media (max-width: 720px) {
    .login {
        grid-template-columns: 1fr;
    }
    aside {
        min-height: auto;
    }
}
</style>
