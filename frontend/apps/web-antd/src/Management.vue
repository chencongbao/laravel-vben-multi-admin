<script setup lang="ts">
import MailCenter from "./MailCenter.vue";
import { me } from "./session";
import Drawer from "./PanelDrawer.vue";
import DataGrid from "./DataGrid.vue";
import { computed, onBeforeUnmount, ref, watch } from "vue";
import {
    Alert,
    Button,
    Input,
    InputPassword,
    InputNumber,
    Pagination,
    Select,
    Switch,
    Tag,
} from "ant-design-vue";
import { VbenButton } from "@vben/common-ui";

type Resource = "users" | "roles" | "permissions" | "menus";
type Verb = "create" | "edit" | "grant" | "assign" | "menus";
type Item = {
    email?: string;
    pending?: string;
    id: number | string;
    label: string;
    active: boolean;
    editable: boolean;
    username?: string;
    code?: string;
    permission?: string;
    position?: number;
    roles?: number[];
    menus?: string[];
    permissions?: string[];
};
type List = {
    version: string;
    total: number;
    items: Item[];
    menuChoices?: { label: string; value: string }[];
    choices?: { label: string; value: string | number }[];
};
const props = defineProps<{
    resource: Resource;
    panel: string;
    grants: string[];
    api: <T>(url: string, body?: object) => Promise<T>;
}>();
const emit = defineEmits<{ changed: [] }>();
const names = { users: "用户", roles: "角色", permissions: "权限", menus: "菜单" };
const title = computed(() => names[props.resource]);
const guidance = {
    users: "仅展示当前主体的成员。停用账号或重新分配角色会撤销该成员的登录令牌。",
    roles: "新角色默认没有权限。系统角色和自己持有的角色受到保护。",
    permissions: "停用权限会阻止该主体的相关接口访问。重新启用后，已有角色授权将恢复。",
    menus: "隐藏菜单只改变导航显示。如需禁止操作，请到权限管理中停用对应权限。",
};
const list = ref<List>(),
    page = ref(1),
    query = ref(""),
    applied = ref(""),
    loading = ref(false),
    saving = ref(false),
    error = ref(""),
    notice = ref("");
const op = ref<Verb>(),
    editing = ref<Item>(),
    reason = ref(""),
    label = ref(""),
    code = ref(""),
    password = ref(""),
    active = ref(true),
    position = ref(0),
    selection = ref<(string | number)[]>([]);
const binding = computed(
    () => op.value === "menus" || op.value === "grant" || op.value === "assign",
);
const action = computed(() =>
    op.value === "menus"
        ? "配置菜单"
        : op.value === "grant"
          ? "配置权限"
          : op.value === "assign"
            ? "分配角色"
            : (op.value === "create" ? "新增" : "编辑") + title.value,
);
const can = (verb: string) =>
    props.grants.includes(props.panel + ".manage." + props.resource + "." + verb);
const enabled = computed(() => !!list.value && !loading.value && !saving.value);
const mailbox = ref<Item>();
const columns = computed(() => [
    { title: title.value + "名称", key: "label" },
    {
        title: { users: "登录账号", roles: "角色编码", permissions: "权限标识", menus: "页面路径" }[
            props.resource
        ],
        key: "code",
    },
    { title: props.resource === "menus" ? "显示状态" : "状态", key: "state", width: 110 },
    {
        title: { users: "角色", roles: "授权项", permissions: "配置范围", menus: "顺序 / 权限" }[
            props.resource
        ],
        key: "info",
    },
    ...(props.resource === "users" ? [{ title: "邮箱绑定", key: "email", width: 245 }] : []),
    { title: "操作", key: "actions", width: props.resource === "roles" ? 252 : 186 },
]);
let sequence = 0;
const message = (e: unknown) => (e instanceof Error ? e.message : "操作未完成");
function close() {
    op.value = undefined;
    editing.value = undefined;
    password.value = "";
    selection.value = [];
    reason.value = "";
    error.value = "";
}
onBeforeUnmount(() => {
    sequence++;
    close();
});
async function load() {
    const current = ++sequence;
    loading.value = true;
    error.value = "";
    list.value = undefined;
    try {
        const params = new URLSearchParams({ page: String(page.value) });
        if (applied.value) params.set("q", applied.value);
        const result = await props.api<List>("manage/" + props.resource + "/read?" + params);
        if (current === sequence) list.value = result;
    } catch (e) {
        if (current === sequence) error.value = message(e);
    } finally {
        if (current === sequence) loading.value = false;
    }
}
watch(
    () => props.resource,
    () => {
        close();
        page.value = 1;
        query.value = applied.value = notice.value = "";
        void load();
    },
    { immediate: true },
);
function search() {
    applied.value = query.value.trim();
    page.value = 1;
    notice.value = "";
    void load();
}
function open(verb: Verb, row?: Item) {
    if (!enabled.value || !can(verb)) return;
    close();
    notice.value = "";
    op.value = verb;
    editing.value = row;
    label.value = row?.label ?? "";
    code.value = "";
    active.value = row?.active ?? true;
    position.value = row?.position ?? 0;
    selection.value =
        verb === "menus"
            ? [...(row?.menus ?? [])]
            : verb === "assign"
              ? [...(row?.roles ?? [])]
              : (row?.permissions ?? []).map((k) => k.slice(props.panel.length + 1));
}
async function save() {
    if (!op.value || !list.value || saving.value) return;
    const current = sequence;
    const data: Record<string, unknown> = {
        version: list.value.version,
        reason: reason.value.trim(),
    };
    if (editing.value) data.id = editing.value.id;
    if (binding.value)
        data[op.value === "menus" ? "menus" : op.value === "grant" ? "permissions" : "roles"] =
            selection.value;
    else {
        data.label = label.value.trim();
        if (op.value === "create") {
            if (props.resource === "users") {
                data.username = code.value.trim();
                data.password = password.value;
            } else data.code = code.value.trim();
        } else data.active = active.value;
        if (props.resource === "menus") data.position = position.value;
    }
    error.value = "";
    saving.value = true;
    try {
        await props.api("manage/" + props.resource + "/" + op.value, data);
        if (current !== sequence) return;
        close();
        notice.value = "已保存";
        emit("changed");
        await load();
    } catch (e) {
        if (current === sequence) {
            error.value = message(e);
            password.value = "";
        }
    } finally {
        saving.value = false;
    }
}
</script>
<template>
    <section class="manager">
        <div class="head">
            <div>
                <h2>{{ title }}管理</h2>
                <p>{{ guidance[resource] }}</p>
            </div>
            <VbenButton v-if="can('create')" :disabled="!enabled" @click="open('create')"
                >新增{{ title }}</VbenButton
            >
        </div>
        <div class="filters">
            <Input
                v-model:value="query"
                allow-clear
                :maxlength="48"
                :placeholder="'搜索' + title + '名称或标识'"
                @press-enter="search"
            />
            <Button type="primary" :loading="loading" @click="search">查询</Button>
            <Button
                @click="
                    query = '';
                    search();
                "
                >重置</Button
            >
        </div>
        <Alert v-if="error && !op" type="error" :message="error" show-icon />
        <Alert v-if="notice" type="success" :message="notice" show-icon />
        <DataGrid
            row-key="id"
            :columns="columns"
            :data-source="list?.items ?? []"
            :loading="loading"
        >
            <template #bodyCell="{ column, record: r }">
                <template v-if="column.key === 'label'"
                    ><strong>{{ r.label }}</strong></template
                >
                <template v-else-if="column.key === 'code'"
                    ><code>{{ r.username ?? r.code ?? r.id }}</code></template
                >
                <template v-else-if="column.key === 'state'"
                    ><Tag :color="r.active ? 'green' : 'default'">{{
                        resource === "menus"
                            ? r.active
                                ? "显示"
                                : "隐藏"
                            : r.active
                              ? "启用"
                              : "停用"
                    }}</Tag></template
                >
                <template v-else-if="column.key === 'info'">
                    <template v-if="resource === 'menus'"
                        >{{ r.position }} · {{ r.permission }}</template
                    >
                    <template v-else-if="resource === 'permissions'">{{
                        r.editable ? "普通权限" : "受保护"
                    }}</template>
                    <template v-else-if="resource === 'roles'">{{
                        r.permissions?.length ?? "—"
                    }}</template>
                    <template v-else>{{ r.roles?.length ?? "—" }}</template>
                </template>
                <template v-else-if="column.key === 'email'">
                    <span>{{ r.email || r.pending || "未绑定" }}</span>
                    <Tag v-if="r.pending" color="orange">待验证</Tag
                    ><Tag v-else-if="r.email" color="green">已验证</Tag>
                    <Button
                        v-if="
                            String(r.id) !== me?.account &&
                            r.active &&
                            r.editable &&
                            !r.email &&
                            can('invite')
                        "
                        type="link"
                        size="small"
                        @click="mailbox = r"
                        >邀请</Button
                    > </template
                ><template v-else-if="column.key === 'actions'">
                    <template v-if="r.editable">
                        <Button
                            v-if="can('edit')"
                            type="link"
                            size="small"
                            @click="open('edit', r as Item)"
                            >编辑</Button
                        >
                        <Button
                            v-if="can('assign') && r.active && list?.choices"
                            type="link"
                            size="small"
                            @click="open('assign', r as Item)"
                            >分配角色</Button
                        >
                        <Button
                            v-if="can('grant') && list?.choices"
                            type="link"
                            size="small"
                            @click="open('grant', r as Item)"
                            >配置权限</Button
                        >
                        <Button
                            v-if="can('menus') && list?.menuChoices"
                            size="small"
                            type="link"
                            @click="open('menus', r as Item)"
                            >配置菜单</Button
                        >
                        <span v-if="!can('edit') && !list?.choices && !list?.menuChoices"
                            >只读</span
                        > </template
                    ><span v-else>受保护</span>
                </template>
            </template>
        </DataGrid>
        <footer v-if="list">
            <span>共 {{ list.total }} 条</span
            ><Pagination
                v-model:current="page"
                :total="list.total"
                :page-size="20"
                :show-size-changer="false"
                @change="load"
            />
        </footer>
        <Drawer :open="!!mailbox" title="邮箱管理" @close="mailbox = undefined"
            ><MailCenter
                v-if="mailbox"
                :target="Number(mailbox.id)"
                :label="mailbox.label"
                @changed="load"
        /></Drawer>
        <Drawer :busy="saving" :open="!!op" :title="action" @close="close">
            <form @submit.prevent="save">
                <p v-if="editing">
                    {{ editing.label }} · {{ editing.username ?? editing.code ?? editing.id }}
                </p>
                <template v-if="binding">
                    <label
                        >{{
                            op === "menus"
                                ? "可见菜单（仍需对应权限）"
                                : op === "grant"
                                  ? "可转授权限"
                                  : "可分配角色"
                        }}
                        <Select
                            v-model:value="selection"
                            mode="multiple"
                            :options="op === 'menus' ? list?.menuChoices : list?.choices"
                            option-filter-prop="label"
                            placeholder="未选择"
                            :not-found-content="'暂无可用项'"
                    /></label>
                    <Alert message="保存将替换现有分配，清空选择将取消全部分配。" type="warning" />
                </template>
                <template v-else>
                    <label v-if="op === 'create'"
                        >{{ resource === "users" ? "登录账号" : "角色编码"
                        }}<Input
                            required
                            v-model:value="code"
                            :maxlength="48"
                            :placeholder="
                                resource === 'users'
                                    ? '至少 3 位字母、数字或 ._-'
                                    : '小写字母开头，至少 2 位'
                            "
                    /></label>
                    <label
                        >{{ title }}名称<Input v-model:value="label" required :maxlength="64"
                    /></label>
                    <label v-if="op === 'create' && resource === 'users'"
                        >初始密码<InputPassword
                            v-model:value="password"
                            autocomplete="new-password"
                            required
                            :maxlength="64"
                            placeholder="14 至 64 位 ASCII 字符"
                    /></label>
                    <label v-if="resource === 'menus'"
                        >显示顺序<InputNumber
                            v-model:value="position"
                            :min="0"
                            :max="9999"
                            :precision="0"
                    /></label>
                    <label v-if="op === 'edit'"
                        >{{ resource === "menus" ? "显示菜单" : "启用" + title
                        }}<Switch v-model:checked="active"
                    /></label>
                </template>
                <label
                    >变更事由<Input
                        v-model:value="reason"
                        required
                        :maxlength="64"
                        placeholder="请填写事由，不含敏感信息"
                /></label>
                <Alert v-if="error" type="error" :message="error" show-icon />
                <Button
                    type="primary"
                    html-type="submit"
                    :disabled="!reason.trim()"
                    :loading="saving"
                    >保存</Button
                >
                <Button :disabled="saving" @click="close">取消</Button>
            </form>
        </Drawer>
    </section>
</template>
<style scoped>
.manager {
    background: hsl(var(--card));
    padding: 26px;
    border-radius: var(--radius);
    margin-top: 12px;
}
.head,
.filters,
footer {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.head,
footer {
    justify-content: space-between;
}
h2 {
    font-size: 21px;
    font-weight: 600;
    margin: 0 0 6px;
}
p,
footer,
.manager span {
    color: hsl(var(--muted-foreground));
}
.filters {
    margin: 22px 0;
}
.filters > :first-child {
    max-width: 300px;
}
footer {
    margin-top: 12px;
}
form,
label {
    display: grid;
    gap: 10px;
}
form {
    gap: 20px;
}
label > :last-child {
    width: 100%;
}
label > .ant-switch {
    width: 44px;
}
code {
    font-size: 13px;
}
</style>
