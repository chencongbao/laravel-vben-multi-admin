<script setup lang="ts">
import type { PanelApi } from './components/list/latestRead';
import type { Item, List, Resource, Verb } from './management/types';

import { computed, onBeforeUnmount, ref, watch } from 'vue';

import { VbenButton } from '@vben/common-ui';
import { $t, $te } from '@vben/locales';

import {
    Alert,
    Button,
    Input,
    Select,
    Tag,
    Tree,
    TreeSelect,
} from 'ant-design-vue';

import {
    BatchActions,
    exportCurrentPage,
    ListField,
    ListPage,
    ListTable,
    type TableAction,
    TableActions,
} from './components/list';
import { accessDenied } from './components/list/latestRead';
import RecordId from './components/list/RecordId.vue';
import { useStatistics } from './components/list/statistics';
import { useListRead } from './components/list/useListRead';
import MailCenter from './MailCenter.vue';
import { managementColumns } from './management/columns';
import EditorFields from './management/EditorFields.vue';
import { useCatalog } from './management/useCatalog';
import Drawer from './PanelDrawer.vue';
import { locked, me } from './session';

const props = defineProps<{
    api: PanelApi;
    grants: string[];
    panel: string;
    resource: Resource;
    targetPanel?: string;
}>();
const emit = defineEmits<{ changed: [] }>();
const { source: statsSource, publish: publishStats } = useStatistics();

const recordId = ref('');

const names = computed(() => ({
    users: $t('business.user'),
    roles: $t('business.role'),
    permissions: $t('business.permission'),
    menus: $t('business.menu'),
}));
const title = computed(() => names.value[props.resource]);
const applied = ref('');
const appliedState = ref('');
const error = ref('');
const list = ref<List>();
const loading = ref(false);
const notice = ref('');
const { begin, page, size, blocked } = useListRead(props.api);

const query = ref('');
const saving = ref(false);

const state = ref('');
const active = ref(true);
const code = ref('');
const editing = ref<Item>();
const label = ref('');
const op = ref<Verb>();
const password = ref('');
const position = ref(0);
const reason = ref('');
const selection = ref<(number | string)[]>([]);
const binding = computed(
    () =>
        op.value === 'logs' ||
        op.value === 'menus' ||
        op.value === 'grant' ||
        op.value === 'assign',
);
const action = computed(() => {
    switch (op.value) {
        case 'assign': {
            return $t('business.assignRoles');
        }
        case 'grant': {
            return $t('business.assignPermissions');
        }
        case 'logs': {
            return $t('business.logAccess');
        }
        case 'menus': {
            return $t('business.assignMenus');
        }
        default: {
            return (
                $t(op.value === 'create' ? 'business.add' : 'business.edit') +
                title.value
            );
        }
    }
});
const can = (verb: string) =>
    props.grants.includes(
        props.panel + '.manage.' + props.resource + '.' + verb,
    );
const enabled = computed(() => !!list.value && !loading.value && !saving.value);
const mailbox = ref<Item>();
const nameLabel = computed(() =>
    props.resource === 'users'
        ? $t('business.displayName')
        : $t('business.itemName', { item: title.value }),
);
const columns = computed(() =>
    managementColumns(props.resource, nameLabel.value),
);
const whiteIp = ref('');
const appliedId = ref('');
const reordered = ref<string[]>();
const selected = ref<string[]>([]);
const target = ref(props.targetPanel ?? props.panel);
const {
    catalog,
    translated,
    displayLabel,
    filtered,
    groups,
    rows,
    bindingTree,
} = useCatalog(props, list, applied, selected, op);
function dropMenu(info: {
    dragNode: { key: number | string };
    dropPosition: number;
    dropToGap: boolean;
    node: { key: number | string; pos?: string };
}) {
    if (
        appliedId.value ||
        applied.value ||
        appliedState.value ||
        loading.value ||
        saving.value
    )
        return;
    const all = list.value?.items ?? [];
    const row = all.find((m) => 'item:' + m.id === info.dragNode.key);
    const dest = all.find((m) => 'item:' + m.id === info.node.key);
    if (
        !row ||
        !dest ||
        row === dest ||
        row.group !== dest.group ||
        !row.editable
    )
        return;
    const ids = all
        .filter((m) => m.group === row.group && m !== row)
        .map((m) => String(m.id));
    const next =
        ids.indexOf(String(dest.id)) +
        ((
            info.dropToGap
                ? info.dropPosition > Number(info.node.pos?.split('-').pop())
                : all.indexOf(row) < all.indexOf(dest)
        )
            ? 1
            : 0);
    ids.splice(next, 0, String(row.id));
    open('edit', row);
    position.value = next;
    reordered.value = ids;
}
function drawerPopup(node: HTMLElement) {
    return node.closest('form') ?? node.parentElement ?? node;
}
function changePanel(value: unknown) {
    if (typeof value !== 'string') return;
    close();
    target.value = value;
    statsSource.value = undefined;
    list.value = undefined;
    reset();
}
let sequence = 0;
const message = (e: unknown) =>
    e instanceof Error ? e.message : $t('business.actionFailed');
function close() {
    op.value = undefined;
    editing.value = undefined;
    password.value = '';
    reordered.value = undefined;
    selection.value = [];
    reason.value = '';
    error.value = '';
}
onBeforeUnmount(() => {
    sequence++;
    close();
});

const pageRows = computed(() =>
    catalog.value
        ? rows.value.slice(
              (page.value - 1) * size.value,
              page.value * size.value,
          )
        : rows.value,
);
const count = computed(() =>
    catalog.value ? rows.value.length : (list.value?.total ?? 0),
);
function listUrl() {
    const params = new URLSearchParams({
        page: String(catalog.value ? 1 : page.value),
        page_size: String(size.value),
    });
    if (appliedId.value) params.set('id', appliedId.value);
    if (catalog.value) params.set('target_panel', target.value);
    if (!catalog.value && applied.value) params.set('q', applied.value);
    if (appliedState.value) params.set('active', appliedState.value);
    return 'manage/' + props.resource + '/read?' + params;
}
async function download() {
    const labels: Record<string, string> = {
        id: catalog.value
            ? $t(
                  props.resource === 'menus'
                      ? 'business.pagePath'
                      : 'business.permissionID',
              )
            : 'ID',
        label: nameLabel.value,
        active: $t(
            props.resource === 'menus'
                ? 'business.visibility'
                : 'business.status',
        ),
    };
    if (props.resource === 'users') labels.username = $t('business.username');
    if (props.resource === 'roles') labels.code = $t('business.roleCode');
    if (props.resource === 'menus') {
        labels.position = $t('business.displayOrder');
        labels.permission = $t('business.permissionID');
    }
    await exportCurrentPage(
        props.api,
        listUrl(),
        pageRows.value.map((r) => String(r.id)),
        $t('menu.' + props.resource),
        labels,
        (k, v) => {
            if (k === 'label') return displayLabel(props.resource, String(v));
            if (k !== 'active') return v;
            return props.resource === 'menus'
                ? $t(v ? 'business.visible' : 'business.hidden')
                : $t(v ? 'business.enabled' : 'business.disabled');
        },
    );
}
const batchKeys = ref<(number | string)[]>([]);
const selectable = computed(
    () => !catalog.value && can('edit') && can('batch'),
);
const eligible = (r: Item) => r.editable;
const available = computed(() =>
    pageRows.value.filter((row) => eligible(row)).map((r) => r.id),
);
const batchActions = computed(() =>
    [true, false].map((active) => ({
        key: active ? 'enable' : 'disable',
        label: $t(active ? 'business.bulkEnable' : 'business.bulkDisable'),
        danger: !active,
        disabled: !pageRows.value.some(
            (r) => batchKeys.value.includes(r.id) && r.active !== active,
        ),
    })),
);
async function runBatch(key: string, ids: (number | string)[], reason: string) {
    if (!selectable.value || !enabled.value || !list.value || locked.value)
        return;
    const current = sequence;
    saving.value = true;
    error.value = notice.value = '';
    try {
        await props.api('manage/' + props.resource + '/batch', {
            ids,
            active: key === 'enable',
            reason,
            version: list.value.version,
        });
        if (current !== sequence) return;
        notice.value = $t('business.saved');
        emit('changed');
        await load();
    } catch (error_) {
        if (current === sequence) error.value = message(error_);
    } finally {
        saving.value = false;
    }
}
async function load(paging = false) {
    batchKeys.value = [];
    const current = ++sequence;
    const request = begin();
    loading.value = true;
    error.value = '';
    try {
        const result = await request.get<List>(listUrl());
        if (request.current() && current === sequence) {
            blocked.value = false;
            list.value = result;
            if (catalog.value) {
                statsSource.value = undefined;
            } else {
                publishStats(props.resource, listUrl(), paging);
            }
            const last = Math.max(1, Math.ceil(count.value / size.value));
            if (page.value > last) {
                page.value = last;
                if (!catalog.value) await load();
            }
        }
    } catch (error_) {
        if (request.current() && current === sequence) {
            blocked.value = accessDenied(error_);
            error.value = message(error_);
            statsSource.value = undefined;
            list.value = undefined;
        }
    } finally {
        if (current === sequence) loading.value = false;
    }
}
function paginate(p: number, n: number) {
    page.value = p;
    size.value = n;
    if (!catalog.value) void load(true);
}
function reset() {
    recordId.value = query.value = state.value = '';
    search();
}
function choose(keys: (number | string)[]) {
    selected.value = keys.map(String);
    page.value = 1;
}
watch(
    () => props.resource,
    () => {
        close();
        page.value = 1;
        target.value = props.targetPanel ?? props.panel;
        recordId.value =
            appliedId.value =
            query.value =
            applied.value =
            notice.value =
                '';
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
    notice.value = '';
    void load();
}
function rowActions(row: Item): TableAction[] {
    const result: TableAction[] = [];
    function add(key: Verb, label: string, short?: string) {
        result.push({
            key,
            label: $t('business.' + label),
            short: short ? $t('business.' + short) : undefined,
            onClick: () => open(key, row),
        });
    }
    if (row.ip_only && can('edit')) add('edit', 'loginWhiteIp', 'actionIp');
    else if (row.editable) {
        if (can('edit')) add('edit', 'edit');
        if (props.resource === 'users') {
            if (can('assign') && row.active && list.value?.choices?.length)
                add('assign', 'assignRoles', 'actionAssign');
            if (
                String(row.id) !== me.value?.account &&
                row.active &&
                !row.email &&
                can('invite')
            )
                result.push({
                    key: 'invite',
                    label: $t('business.invite'),
                    onClick: () => {
                        mailbox.value = row;
                    },
                });
        }
        if (props.resource === 'roles') {
            if (can('grant') && list.value?.choices)
                add('grant', 'assignPermissions', 'actionGrant');
            if (can('menus') && list.value?.menuChoices)
                add('menus', 'assignMenus', 'actionMenus');
        }
    }
    if (
        props.resource === 'roles' &&
        !row.super_admin &&
        list.value?.logChoices
    )
        add('logs', 'logAccess');
    return result;
}
function open(verb: Verb, row?: Item) {
    if (
        !enabled.value ||
        !(verb === 'logs' ? list.value?.logChoices : can(verb))
    )
        return;
    close();
    notice.value = '';
    op.value = verb;
    editing.value = row;
    whiteIp.value = row?.login_white_ip?.join('\n') ?? '';
    label.value = row?.label ?? '';
    code.value = '';
    active.value = row?.active ?? true;
    position.value = row?.position ?? 0;
    if (verb === 'menus') selection.value = [...(row?.menus ?? [])];
    else if (verb === 'assign') selection.value = [...(row?.roles ?? [])];
    else
        selection.value = (row?.permissions ?? [])
            .filter((k) => k.startsWith('admin.audit.') === (verb === 'logs'))
            .map((k) => k.slice(target.value.length + 1));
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
    if (binding.value) {
        const field =
            op.value === 'grant' || op.value === 'logs'
                ? 'permissions'
                : 'roles';
        data[op.value === 'menus' ? 'menus' : field] = selection.value;
    } else {
        if (
            props.resource === 'users' &&
            (op.value === 'create' ||
                editing.value?.login_white_ip !== undefined)
        )
            data.login_white_ip = whiteIp.value
                .split(/\r?\n/)
                .map((v) => v.trim())
                .filter(Boolean);
        data.label = editing.value?.ip_only
            ? editing.value.label
            : label.value.trim();
        if (op.value === 'create') {
            if (props.resource === 'users') {
                data.username = code.value.trim();
                data.password = password.value;
            } else data.code = code.value.trim();
        } else data.active = active.value;
        if (
            props.resource === 'permissions' &&
            label.value.trim().startsWith('permission.') &&
            !$te(label.value.trim()) &&
            !translated(label.value.trim())
        ) {
            error.value = $t('business.invalidPermissionKey');
            return;
        }
        if (props.resource === 'menus') {
            const key = label.value.trim();
            if (
                !/^menu\.[a-zA-Z][a-zA-Z0-9_-]*$/.test(key) ||
                (!$te(key) && !translated(key))
            ) {
                error.value = $t('menu.invalidKey');
                return;
            }
            data.position = position.value;
        }
    }
    error.value = '';
    saving.value = true;
    try {
        await props.api('manage/' + props.resource + '/' + op.value, data);
        if (current !== sequence) return;
        close();
        notice.value = $t('business.saved');
        emit('changed');
        await load();
    } catch (error_) {
        if (current === sequence) {
            error.value = message(error_);
            password.value = '';
        }
    } finally {
        saving.value = false;
    }
}
const listKey = computed(() =>
    (catalog.value || props.resource === 'roles') &&
    target.value !== props.panel
        ? props.resource + '.' + target.value
        : props.resource,
);
</script>
<template>
    <ListPage
        :statistics="statsSource"
        :page-key="listKey"
        :title="$t(`menu.${resource}`)"
        :page="page"
        :page-size="size"
        :total="count"
        :busy="loading || saving"
        :paused="
            batchKeys.length > 0 ||
            locked ||
            blocked ||
            !!op ||
            !!mailbox ||
            !!reordered
        "
        :failed="!!error"
        :reload="load"
        :can-export="list?.can_export"
        :download="download"
        @search="search"
        @reset="reset"
        @change="paginate"
    >
        <template #actions>
            <BatchActions
                v-if="selectable"
                v-model:selected-keys="batchKeys"
                :available="available"
                :actions="batchActions"
                :disabled="!enabled || locked || blocked || !!op || !!mailbox"
                @run="runBatch"
            />
            <div
                v-if="
                    !targetPanel &&
                    catalog &&
                    list?.panels &&
                    list.panels.length > 1
                "
                class="target"
            >
                <span>{{ $t('business.targetPanel') }}</span>
                <Select
                    style="min-width: 180px"
                    :value="target"
                    :disabled="loading || saving || list.panels.length < 2"
                    :options="
                        list.panels.map((p) => ({
                            ...p,
                            label: `${p.label} · ${p.value}`,
                        }))
                    "
                    @change="changePanel"
                />
            </div>
            <VbenButton
                v-if="can('create')"
                :disabled="!enabled"
                @click="open('create')"
            >
                {{ $t('business.add') }}{{ title }}
            </VbenButton>
        </template>
        <template #filters>
            <RecordId v-model="recordId" />
            <ListField :label="$t('business.keyword')">
                <Input
                    v-model:value="query"
                    allow-clear
                    :maxlength="48"
                    :placeholder="$t('business.keyword')"
                />
            </ListField>
        </template>
        <template #advanced>
            <ListField
                :label="
                    $t(
                        resource === 'menus'
                            ? 'business.visibility'
                            : 'business.status',
                    )
                "
            >
                <Select
                    v-model:value="state"
                    :options="[
                        { value: '', label: $t('business.allEntries') },
                        {
                            value: '1',
                            label: $t(
                                resource === 'menus'
                                    ? 'business.visible'
                                    : 'business.enabled',
                            ),
                        },
                        {
                            value: '0',
                            label: $t(
                                resource === 'menus'
                                    ? 'business.hidden'
                                    : 'business.disabled',
                            ),
                        },
                    ]"
                />
            </ListField>
        </template>
        <template #notice>
            <Alert
                v-if="error && !op"
                type="error"
                :message="error"
                show-icon
            />
            <Alert v-if="notice" type="success" :message="notice" show-icon />
        </template>
        <template #sidebar v-if="catalog">
            <aside>
                <Button type="text" block @click="choose([])">
                    {{ $t('business.allEntries') }} · {{ filtered.length }}
                </Button>
                <p v-if="resource === 'menus' && can('edit')">
                    {{ $t('business.dragHint') }}
                </p>
                <Tree
                    v-if="groups.length > 0"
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
                />
            </aside>
        </template>
        <ListTable
            v-model:selected-keys="batchKeys"
            :selectable="selectable"
            :row-selectable="eligible"
            :page-key="listKey"
            row-key="id"
            :columns="columns"
            :data-source="pageRows"
            :loading="loading || saving"
        >
            <template #bodyCell="{ column, record: r }">
                <template v-if="column.key === 'id' && catalog">
                    {{ r.record_id ?? '—' }}
                </template>
                <template v-else-if="column.key === 'label'">
                    <strong>{{ displayLabel(resource, r.label) }}</strong>
                </template>
                <template v-else-if="column.key === 'code'">
                    <code>{{ r.username ?? r.code ?? r.id }}</code>
                </template>
                <template v-else-if="column.key === 'ip_count'">
                    {{
                        r.ip_count == null
                            ? '—'
                            : r.ip_count
                              ? $t('business.ipLimited', { count: r.ip_count })
                              : $t('business.ipOpen')
                    }}
                </template>
                <template v-else-if="column.key === 'state'">
                    <Tag :color="r.active ? 'green' : 'default'">
                        {{
                            resource === 'menus'
                                ? r.active
                                    ? $t('business.visible')
                                    : $t('business.hidden')
                                : r.active
                                  ? $t('business.enabled')
                                  : $t('business.disabled')
                        }}
                    </Tag>
                </template>
                <template v-else-if="column.key === 'info'">
                    <Tag
                        v-if="resource === 'roles' && r.super_admin"
                        color="gold"
                    >
                        {{ $t('business.fullAccess') }}
                    </Tag>
                    <template v-else-if="resource === 'menus'">
                        {{ r.position }} · {{ r.permission }}
                    </template>
                    <template v-else-if="resource === 'permissions'">
                        {{
                            r.editable
                                ? $t('business.standardPermission')
                                : $t('business.protected')
                        }}
                    </template>
                    <template v-else-if="resource === 'roles'">
                        {{
                            `${r.permissions?.length ?? '—'} ${$t(
                                'business.permission',
                            )} · ${r.menus?.length ?? '—'} ${$t(
                                'business.menu',
                            )}`
                        }}
                    </template>
                    <Tag v-else-if="r.super_admin" color="gold">
                        {{ $t('business.superAdministrator') }}
                    </Tag>
                    <template v-else>
                        {{
                            r.role_names
                                ?.map((name: string) =>
                                    displayLabel('roles', name),
                                )
                                .join(' / ') || '—'
                        }}
                    </template>
                </template>
                <template v-else-if="column.key === 'email'">
                    <span>
                        {{ r.email || r.pending || $t('business.unlinked') }}
                    </span>
                    <Tag v-if="r.pending" color="orange">
                        {{ $t('business.pending') }}
                    </Tag>
                    <Tag v-else-if="r.email" color="green">
                        {{ $t('business.verified') }}
                    </Tag>
                </template>
                <template v-else-if="column.key === 'actions'">
                    <TableActions
                        :key="r.id"
                        :actions="rowActions(r as Item)"
                        :disabled="!enabled"
                    >
                        <span>
                            {{
                                $t(
                                    r.editable
                                        ? 'business.readOnly'
                                        : 'business.protected',
                                )
                            }}
                        </span>
                    </TableActions>
                </template>
            </template>
        </ListTable>
    </ListPage>
    <Drawer
        :open="!!mailbox"
        :title="$t('business.manageEmail')"
        @close="mailbox = undefined"
    >
        <MailCenter
            v-if="mailbox"
            :target="Number(mailbox.id)"
            :label="mailbox.label"
            @changed="load()"
        />
    </Drawer>
    <Drawer
        :busy="saving"
        :open="!!op"
        :title="editing?.ip_only ? $t('business.loginWhiteIp') : action"
        @close="close"
    >
        <form @submit.prevent="save">
            <p v-if="editing">
                {{ displayLabel(resource, editing.label) }} ·
                {{ editing.username ?? editing.code ?? editing.id }}
            </p>
            <template v-if="op === 'logs'">
                <p>{{ $t('business.logGrantHelp') }}</p>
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
                        />
                        {{ $t(choice.label) }}
                    </label>
                </div>
            </template>
            <template v-else-if="binding">
                <label>
                    {{
                        op === 'menus'
                            ? $t(
                                  'business.visibleMenusPermissionsStillRequired',
                              )
                            : op === 'grant'
                              ? $t('business.delegablePermissions')
                              : $t('business.availableRoles')
                    }}
                    <TreeSelect
                        v-if="op === 'menus' || op === 'grant'"
                        :get-popup-container="drawerPopup"
                        v-model:value="selection"
                        :tree-data="bindingTree"
                        tree-checkable
                        tree-default-expand-all
                        allow-clear
                        :placeholder="$t('business.noneSelected')"
                    />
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
                    />
                </label>
                <Alert
                    :message="
                        $t('business.savingReplacesExistingAssignmentsClearThe')
                    "
                    type="warning"
                />
            </template>
            <template v-else>
                <EditorFields
                    :op="op"
                    :resource="resource"
                    :editing="editing"
                    :title="title"
                    :name-label="nameLabel"
                    :reordered="!!reordered"
                    v-model:active="active"
                    v-model:code="code"
                    v-model:password="password"
                    v-model:label="label"
                    v-model:white-ip="whiteIp"
                    v-model:position="position"
                />
            </template>
            <label>
                {{ $t('business.changeReason') }}
                <Input
                    v-model:value="reason"
                    required
                    :maxlength="64"
                    :placeholder="
                        $t('business.enterAReasonWithoutSensitiveData')
                    "
                />
            </label>
            <Alert v-if="error" type="error" :message="error" show-icon />
            <Button
                type="primary"
                html-type="submit"
                :disabled="!reason.trim()"
                :loading="saving"
            >
                {{ $t('business.save') }}
            </Button>
            <Button :disabled="saving" @click="close">
                {{ $t('business.cancel') }}
            </Button>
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
    gap: 10px;
    align-items: center;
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
