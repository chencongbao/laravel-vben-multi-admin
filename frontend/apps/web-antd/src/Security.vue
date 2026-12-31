<script setup lang="ts">
import Drawer from "./PanelDrawer.vue";
import DataGrid from "./DataGrid.vue";
import { onMounted, onBeforeUnmount, ref, computed } from "vue";
import { Alert, Button, Input, InputPassword, Select, Tag, Pagination } from "ant-design-vue";

type Tab = "security" | "devices" | "login" | "operation";
type Factor = { enabled: boolean; required: boolean; revision: number };
type Pending = { qr: string; challenge: string; expires_in: number };
type Row = {
    id?: string;
    trace?: string;
    account: string;
    endpoint?: string;
    reason?: string;
    context?: Record<string, unknown>;
    status?: number;
    client?: string;
    network?: string;
    started?: string;
    seen?: string;
    current?: boolean;
    revocable?: boolean;
    permission?: string;
    duration_ms?: number;
    method?: string;
    ip?: string;
    created_at?: string;
};
const props = defineProps<{
    tab: Tab;
    api: <T>(path: string, body?: object) => Promise<T>;
    username: string;
    allDevices: boolean;
}>();
const emit = defineEmits<{ signedOut: [message: string] }>();
const factor = ref<Factor>(),
    pending = ref<Pending>(),
    password = ref(""),
    otp = ref(""),
    busy = ref(false),
    error = ref(""),
    message = ref(""),
    selected = ref<Row>(),
    reason = ref("unused");
const items = ref<Row[]>([]),
    page = ref(1),
    total = ref(0),
    days = ref(7),
    result = ref(""),
    account = ref(""),
    trace = ref("");
const device = computed(() => props.tab === "devices");
const names = {
    security: "Google 双重认证",
    devices: props.allDevices ? "成员设备" : "设备管理",
    login: "登录日志",
    operation: "操作日志",
};
const statuses = [
    { value: "", label: "全部结果" },
    { value: "success", label: "成功" },
    { value: "denied", label: "拒绝" },
    { value: "error", label: "错误" },
];
const labels: Record<string, string> = {
    session: "会话编号",
    before: "变更前",
    after: "变更后",
    target: "操作对象",
    target_account: "目标账号",
    roles: "角色编号",
    user_type: "账号类型",
    revision: "授权版本",
    count: "返回条数",
    page: "页码",
    total: "总数",
    resource: "资源",
    totp: "双重认证",
    revoked: "撤销会话数",
    scope: "范围",
};
const columns = computed(() =>
    device.value
        ? [
              { title: "登录设备", key: "client" },
              { title: "账号", dataIndex: "account" },
              { title: "来源网络", dataIndex: "network" },
              { title: "登录时间", dataIndex: "started" },
              { title: "最近活动", dataIndex: "seen" },
              { title: "操作", key: "actions" },
          ]
        : [
              { title: "时间", dataIndex: "created_at" },
              { title: "账号", dataIndex: "account" },
              { title: "请求", dataIndex: "endpoint" },
              { title: "结果", key: "status" },
              { title: "来源网络", dataIndex: "ip" },
              { title: "操作", key: "actions" },
          ],
);
let alive = true;
let timer: ReturnType<typeof setTimeout> | undefined;
function clearSensitive() {
    clearTimeout(timer);
    pending.value = undefined;
    otp.value = "";
    password.value = "";
}
onBeforeUnmount(() => {
    alive = false;
    clearSensitive();
});
async function run(fn: () => Promise<void>) {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    message.value = "";
    try {
        await fn();
    } catch (e) {
        if (alive) error.value = e instanceof Error ? e.message : "操作未完成";
    } finally {
        busy.value = false;
    }
}
async function read() {
    selected.value = undefined;
    if (props.tab === "security") {
        factor.value = await props.api("security/status");
        return;
    }
    const params = new URLSearchParams({ page: String(page.value) });
    if (!device.value) {
        params.set("days", String(days.value));
        if (result.value) params.set("result", result.value);
        if (account.value.trim()) params.set("account", account.value.trim());
        if (trace.value.trim()) params.set("trace", trace.value.trim());
    }
    items.value = [];
    total.value = 0;
    const out = await props.api<{ items: Row[]; total: number }>(
        (device.value ? (props.allDevices ? "devices" : "profile/devices") : "logs/" + props.tab) +
            "?" +
            params,
    );
    if (alive) {
        items.value = out.items;
        total.value = out.total;
    }
}
function search() {
    page.value = 1;
    void run(read);
}
onMounted(search);
function submit() {
    void run(async () => {
        if (!factor.value) return;
        const auth = {
            username: props.username,
            password: password.value,
            revision: factor.value.revision,
        };
        password.value = "";
        if (pending.value || factor.value.enabled) {
            const body = pending.value
                ? { challenge: pending.value.challenge, otp: otp.value }
                : { ...auth, otp: otp.value };
            otp.value = "";
            await props.api(pending.value ? "security/confirm" : "security/disable", body);
            clearSensitive();
            emit("signedOut", "安全设置已更新，旧会话已撤销。启用验证后请等待下一组验证码再登录。");
        } else {
            const challenge = await props.api<Pending>("security/start", auth);
            if (!alive) return;
            pending.value = challenge;
            timer = setTimeout(() => {
                clearSensitive();
                error.value = "二维码已过期，请重新申请。";
            }, challenge.expires_in * 1000);
        }
    });
}
async function revoke() {
    await run(async () => {
        if (!selected.value) return;
        await props.api(props.allDevices ? "devices/revoke" : "profile/devices/revoke", {
            id: selected.value.id,
            reason: reason.value,
        });
        selected.value = undefined;
        page.value = 1;
        await read();
        message.value = "已撤销该设备的登录会话";
    });
}
function view(row: Row) {
    reason.value = "unused";
    if (device.value) {
        selected.value = row;
        return;
    }
    void run(async () => {
        const details = await props.api<{ items: Row[] }>(
            "logs/" + props.tab + "?days=30&trace=" + encodeURIComponent(row.trace ?? ""),
        );
        if (!details.items[0]) throw new Error("该记录已不可见");
        if (alive) selected.value = details.items[0];
    });
}
</script>
<template>
    <section class="security">
        <div class="heading">
            <h2>{{ names[tab] }}</h2>
            <Button v-if="!pending" :loading="busy" @click="search">刷新</Button>
        </div>
        <Alert v-if="error" show-icon type="error" :message="error" />
        <Alert v-if="message" show-icon type="success" :message="message" />
        <template v-if="tab === 'security'">
            <form v-if="factor" @submit.prevent="submit">
                <div>
                    <Tag :color="factor.enabled ? 'green' : 'orange'">{{
                        factor.enabled ? "已启用" : "未启用"
                    }}</Tag
                    >{{
                        factor.required
                            ? "本后台要求使用双重认证"
                            : "绑定后，登录需要密码和动态验证码"
                    }}
                </div>
                <template v-if="pending">
                    <p>
                        请使用 Google Authenticator 扫描二维码，再输入应用中显示的 6
                        位验证码。二维码 5 分钟内有效，请勿截图或转发。
                    </p>
                    <img
                        :src="pending.qr"
                        alt="Google Authenticator 绑定二维码"
                        width="240"
                        height="240"
                    />
                </template>
                <template v-else-if="!factor.enabled || !factor.required">
                    <label
                        >确认当前账号密码<InputPassword
                            v-model:value="password"
                            autocomplete="current-password"
                            required
                    /></label>
                </template>
                <template v-if="!factor.required || !factor.enabled">
                    <label v-if="pending || factor.enabled"
                        >动态验证码<Input
                            v-model:value="otp"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            pattern="[0-9]{6}"
                            :maxlength="6"
                            required
                    /></label>
                    <p>确认绑定或解绑后，所有后台会话将退出。已用过的验证码不可重复使用。</p>
                    <Button
                        type="primary"
                        :danger="factor.enabled"
                        html-type="submit"
                        :loading="busy"
                        >{{
                            pending ? "确认绑定" : factor.enabled ? "验证并解绑" : "生成绑定二维码"
                        }}</Button
                    >
                    <Button v-if="pending" :disabled="busy" @click="clearSensitive"
                        >关闭二维码</Button
                    >
                </template>
            </form>
        </template>
        <template v-else>
            <p v-if="device">
                {{
                    allDevices ? "当前主体" : "当前账号"
                }}的有效登录会话。设备名称来自客户端，撤销后该会话无法继续访问。时间为 UTC。
            </p>
            <template v-else>
                <p>仅显示当前后台和主体的审计记录。来源网络已脱敏，时间为 UTC。</p>
                <form class="filters" @submit.prevent="search">
                    <Select
                        v-model:value="days"
                        :options="[1, 7, 30].map((n) => ({ value: n, label: '近 ' + n + ' 天' }))"
                    />
                    <Select v-model:value="result" :options="statuses" />
                    <Input
                        v-model:value="account"
                        allow-clear
                        placeholder="账号编号"
                        :maxlength="100"
                    />
                    <Input
                        v-model:value="trace"
                        allow-clear
                        placeholder="请求追踪号"
                        :maxlength="36"
                    />
                    <Button html-type="submit" type="primary" :loading="busy">查询</Button>
                    <Button
                        @click="
                            days = 7;
                            result = account = trace = '';
                            search();
                        "
                        >重置</Button
                    >
                </form>
            </template>
            <DataGrid
                :columns="columns"
                :row-key="device ? 'id' : 'trace'"
                :data-source="items"
                :loading="busy"
            >
                <template #bodyCell="{ column, record: r }">
                    <template v-if="column.key === 'client'"
                        >{{ r.client }} <Tag v-if="r.current" color="blue">当前</Tag></template
                    >
                    <template v-else-if="column.key === 'status'"
                        ><Tag
                            :color="
                                r.status === 200
                                    ? 'green'
                                    : (r.status ?? 0) >= 500
                                      ? 'red'
                                      : 'orange'
                            "
                            >{{ r.status }} ·
                            {{
                                r.status === 200 ? "成功" : (r.status ?? 0) >= 500 ? "错误" : "拒绝"
                            }}</Tag
                        ></template
                    >
                    <template v-else-if="column.key === 'actions'">
                        <Button
                            v-if="!device || (!r.current && r.revocable)"
                            type="link"
                            :danger="device"
                            @click="view(r as Row)"
                            >{{ device ? "撤销会话" : "详情" }}</Button
                        >
                        <span v-else>{{ r.current ? "当前会话" : "只读" }}</span>
                    </template>
                </template>
            </DataGrid>
            <footer>
                共 {{ total }} 条<Pagination
                    :current="page"
                    :total="total"
                    :page-size="20"
                    :disabled="busy"
                    :show-size-changer="false"
                    @change="
                        (p: number) => {
                            page = p;
                            run(read);
                        }
                    "
                />
            </footer>
            <Drawer
                :busy="busy"
                :open="!!selected"
                :title="device ? '撤销登录会话' : '审计详情'"
                @close="selected = undefined"
            >
                <template v-if="selected">
                    <template v-if="device">
                        <p>
                            账号 #{{ selected.account }} · {{ selected.client }} ·
                            {{ selected.network }}
                        </p>
                        <p>登录时间 {{ selected.started }} UTC</p>
                        <form @submit.prevent="revoke">
                            <label
                                >撤销原因<Select
                                    v-model:value="reason"
                                    :options="[
                                        { value: 'unused', label: '不再使用' },
                                        { value: 'unknown', label: '陌生设备' },
                                        { value: 'lost', label: '设备遗失' },
                                    ]"
                            /></label>
                            <Alert v-if="error" type="error" :message="error" />
                            <Button html-type="submit" danger type="primary" :loading="busy"
                                >确认撤销</Button
                            >
                        </form>
                    </template>
                    <dl v-else>
                        <dt>追踪号</dt>
                        <dd>{{ selected.trace }}</dd>
                        <dt>时间 / 账号</dt>
                        <dd>{{ selected.created_at }} UTC · #{{ selected.account }}</dd>
                        <dt>请求 / 耗时</dt>
                        <dd>
                            {{ selected.method }} {{ selected.endpoint }} ·
                            {{ selected.duration_ms }} ms
                        </dd>
                        <dt>状态 / 原因</dt>
                        <dd>{{ selected.status }} · {{ selected.reason }}</dd>
                        <dt>权限</dt>
                        <dd>{{ selected.permission ?? "—" }}</dd>
                        <template v-for="(value, key) in selected.context" :key="key"
                            ><dt>{{ labels[key] ?? key }}</dt>
                            <dd>{{ value }}</dd></template
                        >
                    </dl>
                </template>
            </Drawer>
        </template>
    </section>
</template>
<style scoped>
.security {
    background: hsl(var(--card));
    padding: 26px;
    border-radius: var(--radius);
    margin-top: 12px;
}
.heading,
footer,
.filters {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}
h2 {
    font-size: 21px;
    font-weight: 600;
}
p,
dt,
footer {
    color: hsl(var(--muted-foreground));
    margin: 16px 0;
    line-height: 1.65;
}
dd {
    overflow-wrap: anywhere;
}
dt {
    margin-bottom: 4px;
}
.filters {
    justify-content: flex-start;
    margin-bottom: 20px;
}
.filters .ant-select {
    width: 118px;
}
.filters .ant-input-affix-wrapper {
    width: 180px;
}
form:not(.filters),
label {
    display: grid;
    gap: 12px;
    max-width: 460px;
    margin-top: 12px;
}
</style>
