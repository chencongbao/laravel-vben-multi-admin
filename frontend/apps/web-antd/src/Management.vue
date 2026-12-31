<script setup lang="ts">
import RecordId from "./components/list/RecordId.vue";
const recordId = ref("");
import { $t, $te, i18n } from "@vben/locales";
import MailCenter from "./MailCenter.vue";
import { me, locked } from "./session";
import Drawer from "./PanelDrawer.vue";
import { ListTable, ListPage, ListField, exportCurrentPage } from "./components/list";
import { computed, onBeforeUnmount, ref, watch } from "vue";
import {
    Alert,
    Button,
    Input,
    InputPassword,
    InputNumber,
    Select,
    Switch,
    Tag,
    Tree,
    TreeSelect,
} from "ant-design-vue";
import { VbenButton } from "@vben/common-ui";

type Resource = "users" | "roles" | "permissions" | "menus";
type Verb = "logs" | "create" | "edit" | "grant" | "assign" | "menus";
type Item = {
    email?: string;
    pending?: string;
    id: number | string;
    label: string;
    active: boolean;
    editable: boolean;
    username?: string;
    super_admin?: boolean;
    code?: string;
    permission?: string;
    position?: number;
    roles?: number[];
    role_names?: string[];
    group?: string;
    menus?: string[];
    permissions?: string[];
};
type List = {
    can_export: boolean;
    panels?: { label: string; value: string }[];
    target_panel?: string;
    labels?: Record<string, Record<string, Record<string, string>>>;
    version: string;
    total: number;
    items: Item[];
    logChoices?: { label: string; value: string }[];
    menuChoices?: { group?: string; label: string; value: string }[];
    choices?: { group?: string; label: string; value: string | number }[];
};
const props = defineProps<{
    resource: Resource;
    panel: string;
    grants: string[];
    api: <T>(url: string, body?: object) => Promise<T>;
}>();
const emit = defineEmits<{ changed: [] }>();
function translated(key: string) {
    const [group, id] = key.split(".");
    return group && id ? list.value?.labels?.[i18n.global.locale.value]?.[group]?.[id] : undefined;
}
function displayLabel(resource: string, label: string) {
    if (resource === "menus" || resource === "permissions")
        return translated(label) ?? ($te(label) ? $t(label) : label);
    if (resource === "users" && label === "超级管理员") return $t("business.superAdministrator");
    if (resource === "users" && label === "管理账号") return $t("business.admin");
    if (resource === "roles" && label === "系统管理员") return $t("business.systemAdmin");
    return label;
}
const names = computed(() => ({
    users: $t("business.user"),
    roles: $t("business.role"),
    permissions: $t("business.permission"),
    menus: $t("business.menu"),
}));
const title = computed(() => names.value[props.resource]);
const list = ref<List>(),
    page = ref(1),
    size = ref(20),
    state = ref(""),
    appliedState = ref(""),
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
    () =>
        op.value === "logs" ||
        op.value === "menus" ||
        op.value === "grant" ||
        op.value === "assign",
);
const action = computed(() =>
    op.value === "logs"
        ? $t("business.logAccess")
        : op.value === "menus"
          ? $t("business.assignMenus")
          : op.value === "grant"
            ? $t("business.assignPermissions")
            : op.value === "assign"
              ? $t("business.assignRoles")
              : (op.value === "create" ? $t("business.add") : $t("business.edit")) + title.value,
);
const can = (verb: string) =>
    props.grants.includes(props.panel + ".manage." + props.resource + "." + verb);
const enabled = computed(() => !!list.value && !loading.value && !saving.value);
const mailbox = ref<Item>();
const nameLabel = computed(() =>
    props.resource === "users"
        ? $t("business.displayName")
        : $t("business.itemName", { item: title.value }),
);
const columns = computed(() => [
    { title: nameLabel.value, key: "label", width: props.resource === "users" ? 175 : undefined },
    {
        title: {
            users: $t("business.username"),
            roles: $t("business.roleCode"),
            permissions: $t("business.permissionID"),
            menus: $t("business.pagePath"),
        }[props.resource],
        key: "code",
    },
    {
        title: props.resource === "menus" ? $t("business.visibility") : $t("business.status"),
        key: "state",
        width: 110,
    },
    {
        title: {
            users: $t("business.role"),
            roles: $t("business.grants"),
            permissions: $t("business.scope"),
            menus: $t("business.orderPermission"),
        }[props.resource],
        key: "info",
    },
    ...(props.resource === "users"
        ? [{ title: $t("business.email"), key: "email", width: 245 }]
        : []),
    {
        title: $t("business.actions"),
        key: "actions",
        width: props.resource === "roles" ? (list.value?.logChoices ? 370 : 252) : 186,
    },
]);
const appliedId = ref("");
const catalog = computed(() => ["menus", "permissions"].includes(props.resource));
const target = ref(props.panel),
    selected = ref<string[]>([]),
    reordered = ref<string[]>();
function sectionName(key: string) {
    if (key === "workspace") return $t("business.baseGroup");
    const logs = "menu.panel_audit_" + key.replaceAll("-", "_");
    if ($te(logs)) return $t(logs);
    if (["brand", "security", "smtp"].includes(key)) return $t("business." + key + "Settings");
    if ($te("menu." + key)) return $t("menu." + key);
    if ($te("business." + key)) return $t("business." + key);
    return key;
}
const filtered = computed(() => {
    const items = list.value?.items ?? [];
    if (!catalog.value || !applied.value) return items;
    const keyword = applied.value.toLocaleLowerCase();
    return items.filter((row) =>
        [row.id, row.label, displayLabel(props.resource, row.label), row.permission].some((v) =>
            String(v ?? "")
                .toLocaleLowerCase()
                .includes(keyword),
        ),
    );
});
const groups = computed(() => {
    const map = new Map<string, Item[]>();
    for (const row of filtered.value) {
        const key = row.group ?? "workspace";
        if (!map.has(key)) map.set(key, []);
        map.get(key)!.push(row);
    }
    return Array.from(map, ([key, rows]) => ({
        key: "group:" + key,
        title: sectionName(key),
        children: rows.map((row) => ({
            key: "item:" + row.id,
            title: displayLabel(props.resource, row.label),
        })),
    }));
});
const rows = computed(() => {
    const id = selected.value[0];
    const data = filtered.value;
    if (!id || !catalog.value) return data;
    return data.filter((row) => id === "group:" + row.group || id === "item:" + row.id);
});
const bindingTree = computed(() => {
    const options = op.value === "menus" ? list.value?.menuChoices : list.value?.choices;
    const map = new Map<string, { title: string; value: string | number }[]>();
    for (const choice of options ?? []) {
        const key = choice.group ?? "workspace";
        if (!map.has(key)) map.set(key, []);
        map.get(key)!.push({
            value: choice.value,
            title: displayLabel(op.value === "menus" ? "menus" : "permissions", choice.label),
        });
    }
    return Array.from(map, ([key, children]) => ({
        title: sectionName(key),
        value: "group:" + key,
        children,
    }));
});
function dropMenu(info: {
    dropToGap: boolean;
    dropPosition: number;
    dragNode: { key: string | number };
    node: { key: string | number; pos?: string };
}) {
    if (appliedId.value || applied.value || appliedState.value || loading.value || saving.value)
        return;
    const all = list.value?.items ?? [];
    const row = all.find((m) => "item:" + m.id === info.dragNode.key);
    const dest = all.find((m) => "item:" + m.id === info.node.key);
    if (!row || !dest || row === dest || row.group !== dest.group || !row.editable) return;
    const ids = all.filter((m) => m.group === row.group && m !== row).map((m) => String(m.id));
    const next =
        ids.indexOf(String(dest.id)) +
        ((
            info.dropToGap
                ? info.dropPosition > Number(info.node.pos?.split("-").pop())
                : all.indexOf(row) < all.indexOf(dest)
        )
            ? 1
            : 0);
    ids.splice(next, 0, String(row.id));
    open("edit", row);
    position.value = next;
    reordered.value = ids;
}
function drawerPopup(node: HTMLElement) {
    return node.closest("form") ?? node.parentElement ?? node;
}
function changePanel(value: unknown) {
    if (typeof value !== "string") return;
    close();
    target.value = value;
    list.value = undefined;
    reset();
}
let sequence = 0;
const message = (e: unknown) => (e instanceof Error ? e.message : $t("business.actionFailed"));
function close() {
    op.value = undefined;
    editing.value = undefined;
    password.value = "";
    reordered.value = undefined;
    selection.value = [];
    reason.value = "";
    error.value = "";
}
onBeforeUnmount(() => {
    sequence++;
    close();
});
const blocked = ref(false);
const pageRows = computed(() =>
    catalog.value
        ? rows.value.slice((page.value - 1) * size.value, page.value * size.value)
        : rows.value,
);
const count = computed(() => (catalog.value ? rows.value.length : (list.value?.total ?? 0)));
function listUrl() {
    const params = new URLSearchParams({
        page: String(catalog.value ? 1 : page.value),
        page_size: String(size.value),
    });
    if (appliedId.value) params.set("id", appliedId.value);
    if (catalog.value) params.set("target_panel", target.value);
    if (!catalog.value && applied.value) params.set("q", applied.value);
    if (appliedState.value) params.set("active", appliedState.value);
    return "manage/" + props.resource + "/read?" + params;
}
async function download() {
    const labels: Record<string, string> = {
        id: catalog.value
            ? $t(props.resource === "menus" ? "business.pagePath" : "business.permissionID")
            : "ID",
        label: nameLabel.value,
        active: $t(props.resource === "menus" ? "business.visibility" : "business.status"),
    };
    if (props.resource === "users") labels.username = $t("business.username");
    if (props.resource === "roles") labels.code = $t("business.roleCode");
    if (props.resource === "menus") {
        labels.position = $t("business.displayOrder");
        labels.permission = $t("business.permissionID");
    }
    await exportCurrentPage(
        props.api,
        listUrl(),
        pageRows.value.map((r) => String(r.id)),
        $t("menu." + props.resource),
        labels,
        (k, v) =>
            k === "label"
                ? displayLabel(props.resource, String(v))
                : k === "active"
                  ? props.resource === "menus"
                      ? $t(v ? "business.visible" : "business.hidden")
                      : $t(v ? "business.enabled" : "business.disabled")
                  : v,
    );
}
async function load() {
    const current = ++sequence;
    loading.value = true;
    error.value = "";
    try {
        const result = await props.api<List>(listUrl());
        if (current === sequence) {
            blocked.value = false;
            list.value = result;
            const last = Math.max(1, Math.ceil(count.value / size.value));
            if (page.value > last) {
                page.value = last;
                if (!catalog.value) await load();
            }
        }
    } catch (e) {
        if (current === sequence) {
            blocked.value = [401, 403, 423].includes(Number((e as { status?: number })?.status));
            error.value = message(e);
            list.value = undefined;
        }
    } finally {
        if (current === sequence) loading.value = false;
    }
}
function paginate(p: number, n: number) {
    page.value = p;
    size.value = n;
    if (!catalog.value) void load();
}
function reset() {
    recordId.value = query.value = state.value = "";
    search();
}
function choose(keys: (string | number)[]) {
    selected.value = keys.map(String);
    page.value = 1;
}
watch(
    () => props.resource,
    () => {
        close();
        page.value = 1;
        target.value = props.panel;
        recordId.value = appliedId.value = query.value = applied.value = notice.value = "";
        void load();
    },
    { immediate: true },
);
function search() {
    appliedId.value = recordId.value.trim();
    appliedState.value = state.value;
    selected.value = [];
    applied.value = query.value.trim();
    page.value = 1;
    notice.value = "";
    void load();
}
function open(verb: Verb, row?: Item) {
    if (!enabled.value || !(verb === "logs" ? list.value?.logChoices : can(verb))) return;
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
              : (row?.permissions ?? [])
                    .filter((k) => k.startsWith("admin.audit.") === (verb === "logs"))
                    .map((k) => k.slice(props.panel.length + 1));
}
async function save() {
    if (!op.value || !list.value || saving.value) return;
    const current = sequence;
    const data: Record<string, unknown> = {
        version: list.value.version,
        reason: reason.value.trim(),
    };
    if (catalog.value) data.target_panel = list.value.target_panel;
    if (reordered.value) data.order = reordered.value;
    if (editing.value) data.id = editing.value.id;
    if (binding.value)
        data[
            op.value === "menus"
                ? "menus"
                : op.value === "grant" || op.value === "logs"
                  ? "permissions"
                  : "roles"
        ] = selection.value;
    else {
        data.label = label.value.trim();
        if (op.value === "create") {
            if (props.resource === "users") {
                data.username = code.value.trim();
                data.password = password.value;
            } else data.code = code.value.trim();
        } else data.active = active.value;
        if (
            props.resource === "permissions" &&
            label.value.trim().startsWith("permission.") &&
            !$te(label.value.trim()) &&
            !translated(label.value.trim())
        ) {
            error.value = $t("business.invalidPermissionKey");
            return;
        }
        if (props.resource === "menus") {
            const key = label.value.trim();
            if (!/^menu\.[a-zA-Z][a-zA-Z0-9_-]*$/.test(key) || (!$te(key) && !translated(key))) {
                error.value = $t("menu.invalidKey");
                return;
            }
            data.position = position.value;
        }
    }
    error.value = "";
    saving.value = true;
    try {
        await props.api("manage/" + props.resource + "/" + op.value, data);
        if (current !== sequence) return;
        close();
        notice.value = $t("business.saved");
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
    <ListPage
        :title="$t('menu.' + resource)"
        :page="page"
        :page-size="size"
        :total="count"
        :busy="loading || saving"
        :paused="locked || blocked || !!op || !!mailbox || !!reordered"
        :failed="!!error"
        :reload="load"
        :can-export="list?.can_export"
        :download="download"
        @search="search"
        @reset="reset"
        @change="paginate"
    >
        <template #actions>
            <div v-if="catalog && list?.panels && list.panels.length > 1" class="target">
                <span>{{ $t("business.targetPanel") }}</span>
                <Select
                    style="min-width: 180px"
                    :value="target"
                    :disabled="loading || saving || list.panels.length < 2"
                    :options="list.panels.map((p) => ({ ...p, label: p.label + ' · ' + p.value }))"
                    @change="changePanel"
                />
            </div>
            <VbenButton v-if="can('create')" :disabled="!enabled" @click="open('create')"
                >{{ $t("business.add") }}{{ title }}</VbenButton
            >
        </template>
        <template #filters
            ><RecordId v-model="recordId" />
            <ListField :label="$t('business.keyword')" wide>
                <Input
                    v-model:value="query"
                    allow-clear
                    :maxlength="48"
                    :placeholder="$t('business.keyword')"
                />
            </ListField>
            <ListField
                :label="$t(resource === 'menus' ? 'business.visibility' : 'business.status')"
            >
                <Select
                    v-model:value="state"
                    :options="[
                        { value: '', label: $t('business.allEntries') },
                        {
                            value: '1',
                            label: $t(
                                resource === 'menus' ? 'business.visible' : 'business.enabled',
                            ),
                        },
                        {
                            value: '0',
                            label: $t(
                                resource === 'menus' ? 'business.hidden' : 'business.disabled',
                            ),
                        },
                    ]"
                />
            </ListField>
        </template>
        <template #notice>
            <Alert v-if="error && !op" type="error" :message="error" show-icon />
            <Alert v-if="notice" type="success" :message="notice" show-icon /> </template
        ><template #sidebar v-if="catalog"
            ><aside>
                <Button type="text" block @click="choose([])"
                    >{{ $t("business.allEntries") }} · {{ filtered.length }}</Button
                >
                <p v-if="resource === 'menus' && can('edit')">{{ $t("business.dragHint") }}</p>
                <Tree
                    v-if="groups.length"
                    :selected-keys="selected"
                    @update:selected-keys="choose"
                    :tree-data="groups"
                    block-node
                    default-expand-all
                    :draggable="
                        resource === 'menus' &&
                        can('edit') &&
                        !appliedId &&
                        !applied &&
                        !appliedState &&
                        !loading
                    "
                    @drop="dropMenu"
                /></aside
        ></template>
        <ListTable
            :page-key="catalog && target !== panel ? resource + '.' + target : resource"
            row-key="id"
            :columns="columns"
            :data-source="pageRows"
            :loading="loading"
        >
            <template #bodyCell="{ column, record: r }">
                <template v-if="column.key === 'label'"
                    ><strong>{{ displayLabel(resource, r.label) }}</strong></template
                >
                <template v-else-if="column.key === 'code'"
                    ><code>{{ r.username ?? r.code ?? r.id }}</code></template
                >
                <template v-else-if="column.key === 'state'"
                    ><Tag :color="r.active ? 'green' : 'default'">{{
                        resource === "menus"
                            ? r.active
                                ? $t("business.visible")
                                : $t("business.hidden")
                            : r.active
                              ? $t("business.enabled")
                              : $t("business.disabled")
                    }}</Tag></template
                >
                <template v-else-if="column.key === 'info'">
                    <template v-if="resource === 'menus'"
                        >{{ r.position }} · {{ r.permission }}</template
                    >
                    <template v-else-if="resource === 'permissions'">{{
                        r.editable ? $t("business.standardPermission") : $t("business.protected")
                    }}</template>
                    <template v-else-if="resource === 'roles'">{{
                        (r.permissions?.length ?? "—") +
                        " " +
                        $t("business.permission") +
                        " · " +
                        (r.menus?.length ?? "—") +
                        " " +
                        $t("business.menu")
                    }}</template>
                    <Tag v-else-if="r.super_admin" color="gold">{{
                        $t("business.superAdministrator")
                    }}</Tag
                    ><template v-else>{{
                        r.role_names
                            ?.map((name: string) => displayLabel("roles", name))
                            .join(" / ") || "—"
                    }}</template>
                </template>
                <template v-else-if="column.key === 'email'">
                    <span>{{ r.email || r.pending || $t("business.unlinked") }}</span>
                    <Tag v-if="r.pending" color="orange">{{ $t("business.pending") }}</Tag
                    ><Tag v-else-if="r.email" color="green">{{ $t("business.verified") }}</Tag>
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
                        >{{ $t("business.invite") }}</Button
                    > </template
                ><template v-else-if="column.key === 'actions'">
                    <Button
                        v-if="resource === 'roles' && list?.logChoices"
                        type="link"
                        size="small"
                        @click="open('logs', r as Item)"
                        >{{ $t("business.logAccess") }}</Button
                    >
                    <template v-if="r.editable">
                        <Button
                            v-if="can('edit')"
                            type="link"
                            size="small"
                            @click="open('edit', r as Item)"
                            >{{ $t("business.edit") }}</Button
                        >
                        <Button
                            v-if="can('assign') && r.active && list?.choices"
                            type="link"
                            size="small"
                            @click="open('assign', r as Item)"
                            >{{ $t("business.assignRoles") }}</Button
                        >
                        <Button
                            v-if="can('grant') && list?.choices"
                            type="link"
                            size="small"
                            @click="open('grant', r as Item)"
                            >{{ $t("business.assignPermissions") }}</Button
                        >
                        <Button
                            v-if="can('menus') && list?.menuChoices"
                            size="small"
                            type="link"
                            @click="open('menus', r as Item)"
                            >{{ $t("business.assignMenus") }}</Button
                        >
                        <span v-if="!can('edit') && !list?.choices && !list?.menuChoices">{{
                            $t("business.readOnly")
                        }}</span> </template
                    ><span v-else>{{ $t("business.protected") }}</span>
                </template>
            </template>
        </ListTable></ListPage
    >
    <Drawer :open="!!mailbox" :title="$t('business.manageEmail')" @close="mailbox = undefined"
        ><MailCenter
            v-if="mailbox"
            :target="Number(mailbox.id)"
            :label="mailbox.label"
            @changed="load"
    /></Drawer>
    <Drawer :busy="saving" :open="!!op" :title="action" @close="close">
        <form @submit.prevent="save">
            <p v-if="editing">
                {{ displayLabel(resource, editing.label) }} ·
                {{ editing.username ?? editing.code ?? editing.id }}
            </p>
            <template v-if="op === 'logs'">
                <p>{{ $t("business.logGrantHelp") }}</p>
                <div class="grid grid-cols-2 gap-x-3 gap-y-4">
                    <label
                        v-for="choice in list?.logChoices"
                        :key="choice.value"
                        class="log-choice"
                    >
                        <input
                            type="checkbox"
                            v-model="selection"
                            :value="choice.value"
                            :disabled="saving"
                        />{{ $t(choice.label) }}
                    </label>
                </div>
            </template>
            <template v-else-if="binding">
                <label
                    >{{
                        op === "menus"
                            ? $t("business.visibleMenusPermissionsStillRequired")
                            : op === "grant"
                              ? $t("business.delegablePermissions")
                              : $t("business.availableRoles")
                    }}
                    <TreeSelect
                        v-if="op === 'menus' || op === 'grant'"
                        :get-popup-container="drawerPopup"
                        v-model:value="selection"
                        :tree-data="bindingTree"
                        tree-checkable
                        tree-default-expand-all
                        allow-clear
                        :placeholder="$t('business.noneSelected')" />
                    <Select
                        v-else
                        :get-popup-container="drawerPopup"
                        v-model:value="selection"
                        mode="multiple"
                        :options="
                            list?.choices?.map((m) => ({
                                ...m,
                                label: displayLabel('roles', m.label),
                            }))
                        "
                        option-filter-prop="label"
                        :placeholder="$t('business.noneSelected')"
                        :not-found-content="$t('business.noOptions')"
                /></label>
                <Alert
                    :message="$t('business.savingReplacesExistingAssignmentsClearThe')"
                    type="warning"
                />
            </template>
            <template v-else>
                <label v-if="op === 'create'"
                    >{{ resource === "users" ? $t("business.username") : $t("business.roleCode")
                    }}<Input
                        required
                        v-model:value="code"
                        :maxlength="48"
                        :placeholder="
                            resource === 'users'
                                ? $t('business.atLeast3LettersDigitsOr')
                                : $t('business.startWithALowercaseLetterAt')
                        "
                /></label>
                <label
                    >{{
                        resource === "menus"
                            ? $t("menu.key")
                            : resource === "permissions" && label.startsWith("permission.")
                              ? $t("business.permissionKey")
                              : nameLabel
                    }}<Input v-model:value="label" required :maxlength="64"
                /></label>
                <label v-if="op === 'create' && resource === 'users'"
                    >{{ $t("business.initialPassword")
                    }}<InputPassword
                        v-model:value="password"
                        autocomplete="new-password"
                        required
                        :maxlength="64"
                        :placeholder="$t('business.hint1464ASCIICharacters')"
                /></label>
                <label v-if="resource === 'menus'"
                    >{{ $t("business.displayOrder")
                    }}<InputNumber
                        :disabled="!!reordered"
                        v-model:value="position"
                        :min="0"
                        :max="9999"
                        :precision="0"
                /></label>
                <label v-if="op === 'edit'"
                    >{{
                        resource === "menus"
                            ? $t("business.showMenu")
                            : $t("business.enableItem") + title
                    }}<Switch v-model:checked="active"
                /></label>
            </template>
            <label
                >{{ $t("business.changeReason")
                }}<Input
                    v-model:value="reason"
                    required
                    :maxlength="64"
                    :placeholder="$t('business.enterAReasonWithoutSensitiveData')"
            /></label>
            <Alert v-if="error" type="error" :message="error" show-icon />
            <Button
                type="primary"
                html-type="submit"
                :disabled="!reason.trim()"
                :loading="saving"
                >{{ $t("business.save") }}</Button
            >
            <Button :disabled="saving" @click="close">{{ $t("business.cancel") }}</Button>
        </form>
    </Drawer>
</template>
<style scoped>
aside p {
    padding: 6px;
    font-size: 12px;
    color: hsl(var(--muted-foreground));
}
.target {
    display: flex;
    align-items: center;
    gap: 10px;
}
form,
label {
    display: grid;
    gap: 10px;
}
form {
    position: relative;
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
.log-choice {
    display: flex;
    gap: 6px;
    align-items: center;
    cursor: pointer;
}
.log-choice input {
    width: 16px;
    height: 16px;
    margin: 0;
    accent-color: hsl(var(--primary));
}
</style>
