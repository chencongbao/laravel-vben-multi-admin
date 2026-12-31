<script setup lang="ts">
import SettingsForm from "./SettingsForm.vue";
import Drawer from "./PanelDrawer.vue";
import DataGrid from "./DataGrid.vue";
import { ref, onMounted } from "vue";
import { Alert, Button, Input, InputNumber, Pagination, Switch, Tag } from "ant-design-vue";
type Entry = {
    id?: number;
    category: string;
    code: string;
    label: string;
    position: number;
    active: boolean;
};
type Settings = { welcome: string; page_size: number };
const props = defineProps<{
    resource: "settings" | "dictionary";
    panel: string;
    grants: string[];
    api: <T>(endpoint: string, body?: object) => Promise<T>;
}>();
const emit = defineEmits<{ saved: [welcome: string] }>();
const can = (verb: string) =>
    props.grants.includes([props.panel, "manage", props.resource, verb].join("."));
const settings = ref<Settings>({ welcome: "", page_size: 10 });
const draft = ref<Entry>(),
    items = ref<Entry[]>([]),
    page = ref(1),
    total = ref(0),
    size = ref(10);
const query = ref(""),
    reason = ref(""),
    version = ref(""),
    busy = ref(false),
    error = ref(""),
    success = ref("");
const base = "manage/" + props.resource + "/";
let filter = "";
async function load(n = 1, search = filter) {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    version.value = "";
    items.value = [];
    reason.value = "";
    try {
        if (props.resource === "settings") {
            const data = await props.api<{ items: [Settings]; version: string }>(base + "read");
            settings.value = data.items[0];
            version.value = data.version;
        } else {
            const data = await props.api<{
                items: Entry[];
                total: number;
                page_size: number;
                version: string;
            }>(base + "read?page=" + n + "&q=" + encodeURIComponent(search));
            items.value = data.items;
            size.value = data.page_size;
            total.value = data.total;
            page.value = n;
            filter = search;
            version.value = data.version;
        }
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        busy.value = false;
    }
}
function open(row?: Entry) {
    draft.value = row
        ? { ...row }
        : { category: "", code: "", label: "", position: 0, active: true };
    reason.value = error.value = success.value = "";
}
function saveSettings(welcome: string, size: number, why: string) {
    if (!can("edit") || busy.value || !version.value) return;
    settings.value = { welcome, page_size: size };
    reason.value = why;
    void save();
}
async function save() {
    if (busy.value || !version.value || !reason.value.trim()) return;
    busy.value = true;
    error.value = success.value = "";
    const row = draft.value;
    const body = row
        ? row.id
            ? { id: row.id, label: row.label, active: row.active, position: row.position }
            : row
        : settings.value;
    try {
        await props.api(base + (row && !row.id ? "create" : "edit"), {
            ...body,
            version: version.value,
            reason: reason.value,
        });
        if (!row) emit("saved", settings.value.welcome);
        draft.value = undefined;
        success.value = "已保存";
        busy.value = false;
        await load(page.value);
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        busy.value = false;
    }
}
onMounted(() => load());
</script>
<template>
    <article>
        <header>
            <h2>{{ resource === "settings" ? "系统设置" : "数据字典" }}</h2>
            <Button
                :disabled="busy"
                @click="
                    success = '';
                    load(page);
                "
                >重新加载</Button
            >
        </header>
        <Alert v-if="error && !draft" type="error" :message="error" show-icon />
        <Alert v-if="success" type="success" :message="success" show-icon />
        <template v-if="resource === 'settings'">
            <p>仅对当前后台和主体生效。欢迎语对所有登录成员可见，请勿填写敏感信息。</p>
            <SettingsForm
                v-if="version && can('edit')"
                :key="version"
                :welcome="settings.welcome"
                :size="settings.page_size"
                :busy="busy"
                @save="saveSettings"
            />
            <div v-else-if="version" class="fields">
                <p>工作台欢迎语　{{ settings.welcome }}</p>
                <p>字典每页条数　{{ settings.page_size }}</p>
            </div>
        </template>
        <template v-else>
            <header>
                <Input
                    v-model:value="query"
                    placeholder="分类、编码或名称"
                    allow-clear
                    :maxlength="48"
                    style="max-width: 320px"
                    @press-enter="load(1, query)"
                />
                <Button :disabled="busy" @click="load(1, query)">查询字典</Button>
                <Button
                    v-if="can('create')"
                    type="primary"
                    :disabled="!version || busy"
                    @click="open()"
                    >新增字典项</Button
                >
            </header>
            <DataGrid
                row-key="id"
                :data-source="items"
                :loading="busy"
                :columns="[
                    { title: '分类', dataIndex: 'category' },
                    { title: '编码', dataIndex: 'code' },
                    { title: '名称', dataIndex: 'label' },
                    { title: '排序', dataIndex: 'position' },
                    { title: '状态', key: 'active' },
                    ...(can('edit') ? [{ title: '操作', key: 'actions' }] : []),
                ]"
            >
                <template #bodyCell="{ column, record: row }">
                    <Tag v-if="column.key === 'active'" :color="row.active ? 'green' : 'default'">{{
                        row.active ? "启用" : "停用"
                    }}</Tag>
                    <Button v-else-if="can('edit')" type="link" :disabled="busy" @click="open(row)"
                        >编辑字典项</Button
                    >
                </template></DataGrid
            >
            <Pagination
                v-if="version"
                :disabled="busy"
                :current="page"
                :total="total"
                :page-size="size"
                :show-size-changer="false"
                @change="(n) => load(n)"
            />
            <Drawer
                :busy="busy"
                :open="!!draft"
                :title="draft?.id ? '编辑字典项' : '新增字典项'"
                @close="!busy && (draft = undefined)"
            >
                <div v-if="draft" class="fields">
                    <Alert v-if="error" type="error" :message="error" />
                    <p>分类和编码以小写字母开头，可含数字和下划线，保存后不可更改。</p>
                    <label
                        >分类<Input
                            v-model:value="draft.category"
                            :maxlength="32"
                            :disabled="!!draft.id || busy"
                    /></label>
                    <label
                        >编码<Input
                            v-model:value="draft.code"
                            :maxlength="32"
                            :disabled="!!draft.id || busy"
                    /></label>
                    <label
                        >名称<Input v-model:value="draft.label" :maxlength="64" :disabled="busy"
                    /></label>
                    <label
                        >排序<InputNumber
                            v-model:value="draft.position"
                            :min="0"
                            :max="9999"
                            :precision="0"
                            :disabled="busy"
                    /></label>
                    <div>启用 <Switch v-model:checked="draft.active" :disabled="busy" /></div>
                    <label
                        >修改原因<Input v-model:value="reason" :maxlength="64" :disabled="busy"
                    /></label>
                    <Button
                        type="primary"
                        :disabled="
                            busy ||
                            !reason.trim() ||
                            !draft.code ||
                            !draft.category ||
                            !draft.label.trim()
                        "
                        @click="save"
                        >保存字典项</Button
                    >
                </div></Drawer
            >
        </template>
    </article>
</template>
<style scoped>
article {
    background: hsl(var(--card));
    padding: 24px;
    border-radius: var(--radius);
    margin-top: 12px;
    color: inherit;
    display: grid;
    gap: 18px;
    grid-template-columns: minmax(0, 1fr);
}
header {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
h2 {
    font-size: 20px;
    font-weight: 600;
    margin-right: auto;
}
.fields,
label {
    display: grid;
    gap: 10px;
    max-width: 480px;
}
.fields {
    gap: 18px;
}
p {
    color: hsl(var(--muted-foreground));
}
</style>
