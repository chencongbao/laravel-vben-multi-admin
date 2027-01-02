<script setup lang="ts">
import type { PanelApi } from './components/list/latestRead';

import { onMounted, ref } from 'vue';

import { $t } from '@vben/locales';

import { Alert, Button, Input, InputNumber, Switch, Tag } from 'ant-design-vue';

import {
    ListTable as DataGrid,
    ListField,
    ListPage,
    TableActions,
} from './components/list';
import { accessDenied } from './components/list/latestRead';
import RecordId from './components/list/RecordId.vue';
import { useListRead } from './components/list/useListRead';
import Drawer from './PanelDrawer.vue';
import { locked } from './session';
import SettingsForm from './SettingsForm.vue';

const props = defineProps<{
    api: PanelApi;
    grants: string[];
    panel: string;
    resource: 'dictionary' | 'settings';
}>();
const emit = defineEmits<{ saved: [welcome: string] }>();
const recordId = ref('');

type Entry = {
    active: boolean;
    category: string;
    code: string;
    id?: number;
    label: string;
    position: number;
};
type Settings = { page_size: number; welcome: string };

const can = (verb: string) =>
    props.grants.includes(
        [props.panel, 'manage', props.resource, verb].join('.'),
    );
const settings = ref<Settings>({ welcome: '', page_size: 10 });
const draft = ref<Entry>();
const items = ref<Entry[]>([]);
const { begin, blocked, page, total } = useListRead(props.api);

const size = ref(10);
const busy = ref(false);
const error = ref('');
const query = ref('');
const reason = ref('');
const success = ref('');
const version = ref('');
const base = 'manage/' + props.resource + '/';
let appliedId = '';
let filter = '';
async function load(n = 1, search = filter, id = appliedId) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    version.value = '';
    items.value = [];
    reason.value = '';
    const request = begin();
    try {
        if (props.resource === 'settings') {
            const data = await request.get<{
                items: [Settings];
                version: string;
            }>(base + 'read');
            if (!request.current()) return;
            blocked.value = false;
            settings.value = data.items[0];
            version.value = data.version;
        } else {
            const data = await request.get<{
                items: Entry[];
                page_size: number;
                total: number;
                version: string;
            }>(
                base +
                    'read?page=' +
                    n +
                    '&q=' +
                    encodeURIComponent(search) +
                    (id ? '&id=' + encodeURIComponent(id) : ''),
            );
            if (!request.current()) return;
            blocked.value = false;
            items.value = data.items;
            size.value = data.page_size;
            total.value = data.total;
            page.value = n;
            filter = search;
            appliedId = id;
            version.value = data.version;
        }
    } catch (error_) {
        if (!request.current()) return;
        blocked.value = accessDenied(error_);
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
function open(row?: Entry) {
    draft.value = row
        ? { ...row }
        : { category: '', code: '', label: '', position: 0, active: true };
    reason.value = error.value = success.value = '';
}
function saveSettings(welcome: string, size: number, why: string) {
    if (!can('edit') || busy.value || !version.value) return;
    settings.value = { welcome, page_size: size };
    reason.value = why;
    void save();
}
async function save() {
    if (busy.value || !version.value || !reason.value.trim()) return;
    busy.value = true;
    error.value = success.value = '';
    const row = draft.value;
    const body = row?.id
        ? {
              id: row.id,
              label: row.label,
              active: row.active,
              position: row.position,
          }
        : (row ?? settings.value);
    try {
        await props.api(base + (row && !row.id ? 'create' : 'edit'), {
            ...body,
            version: version.value,
            reason: reason.value,
        });
        if (!row) emit('saved', settings.value.welcome);
        draft.value = undefined;
        success.value = $t('business.saved');
        busy.value = false;
        await load(page.value);
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
function resetFilters() {
    recordId.value = '';
    query.value = '';
    void load(1, '', '');
}
onMounted(() => load());
</script>
<template>
    <article v-if="resource === 'settings'">
        <header>
            <h2>{{ $t(`menu.${resource}`) }}</h2>
            <Button
                :disabled="busy"
                @click="
                    success = '';
                    load(page);
                "
            >
                {{ $t('business.reload') }}
            </Button>
        </header>
        <Alert v-if="error && !draft" type="error" :message="error" show-icon />
        <Alert v-if="success" type="success" :message="success" show-icon />

        <p>{{ $t('business.appliesToThisPanelAndOrganizationText') }}</p>
        <SettingsForm
            v-if="version && can('edit')"
            :key="version"
            :welcome="settings.welcome"
            :size="settings.page_size"
            :busy="busy"
            @save="saveSettings"
        />
        <div v-else-if="version" class="fields">
            <p>
                {{ $t('business.dashboardWelcomeMessage') }}&#x3000;{{
                    settings.welcome
                }}
            </p>
            <p>
                {{ $t('business.dictionaryPageSize') }}&#x3000;{{
                    settings.page_size
                }}
            </p>
        </div>
    </article>
    <template v-else>
        <ListPage
            page-key="dictionary"
            :title="$t(`menu.${resource}`)"
            :busy="busy"
            :page="page"
            :page-size="size"
            :total="total"
            fixed-size
            :failed="!!error"
            :paused="blocked || locked || !!draft"
            :reload="() => load(page)"
            @search="load(1, query, recordId.trim())"
            @reset="resetFilters"
            @change="(n) => load(n)"
        >
            <template #actions>
                <Button
                    v-if="can('create')"
                    type="primary"
                    :disabled="!version || busy"
                    @click="open()"
                >
                    {{ $t('business.addEntry') }}
                </Button>
            </template>
            <template #filters>
                <RecordId v-model="recordId" />
                <ListField :label="$t('business.keyword')">
                    <Input
                        v-model:value="query"
                        :placeholder="$t('business.categoryCodeOrName')"
                        allow-clear
                        :maxlength="48"
                    />
                </ListField>
            </template>
            <template #notice>
                <Alert
                    v-if="error && !draft"
                    type="error"
                    :message="error"
                    show-icon
                />
                <Alert
                    v-if="success"
                    type="success"
                    :message="success"
                    show-icon
                />
            </template>
            <DataGrid
                page-key="dictionary"
                row-key="id"
                :data-source="items"
                :loading="busy"
                :columns="[
                    { title: $t('business.category'), dataIndex: 'category' },
                    { title: $t('business.code'), dataIndex: 'code' },
                    { title: $t('business.name'), dataIndex: 'label' },
                    { title: $t('business.sortOrder'), dataIndex: 'position' },
                    { title: $t('business.status'), key: 'active' },
                    ...(can('edit')
                        ? [{ title: $t('business.actions'), key: 'actions' }]
                        : []),
                ]"
            >
                <template #bodyCell="{ column, record: row }">
                    <Tag
                        v-if="column.key === 'active'"
                        :color="row.active ? 'green' : 'default'"
                    >
                        {{
                            row.active
                                ? $t('business.enabled')
                                : $t('business.disabled')
                        }}
                    </Tag>
                    <TableActions
                        v-else-if="column.key === 'actions' && can('edit')"
                        :disabled="busy"
                        :actions="[
                            {
                                key: 'edit',
                                label: $t('business.edit'),
                                onClick: () => open(row),
                            },
                        ]"
                    />
                </template>
            </DataGrid>
        </ListPage>
        <Drawer
            :busy="busy"
            :open="!!draft"
            :title="
                draft?.id ? $t('business.editEntry') : $t('business.addEntry')
            "
            @close="!busy && (draft = undefined)"
        >
            <div v-if="draft" class="fields">
                <Alert v-if="error" type="error" :message="error" />
                <p>{{ $t('business.categoryAndCodeMustStartWith') }}</p>
                <label>
                    {{ $t('business.category') }}
                    <Input
                        v-model:value="draft.category"
                        :maxlength="32"
                        :disabled="!!draft.id || busy"
                    />
                </label>
                <label>
                    {{ $t('business.code') }}
                    <Input
                        v-model:value="draft.code"
                        :maxlength="32"
                        :disabled="!!draft.id || busy"
                    />
                </label>
                <label>
                    {{ $t('business.name') }}
                    <Input
                        v-model:value="draft.label"
                        :maxlength="64"
                        :disabled="busy"
                    />
                </label>
                <label>
                    {{ $t('business.sortOrder') }}
                    <InputNumber
                        v-model:value="draft.position"
                        :min="0"
                        :max="9999"
                        :precision="0"
                        :disabled="busy"
                    />
                </label>
                <div>
                    {{ $t('business.enabled') }}
                    <Switch v-model:checked="draft.active" :disabled="busy" />
                </div>
                <label>
                    {{ $t('business.reasonForChange') }}
                    <Input
                        v-model:value="reason"
                        :maxlength="64"
                        :disabled="busy"
                    />
                </label>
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
                >
                    {{ $t('business.saveEntry') }}
                </Button>
            </div>
        </Drawer>
    </template>
</template>
<style scoped>
article {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 18px;
    padding: 24px;
    margin-top: 12px;
    color: inherit;
    background: hsl(var(--card));
    border-radius: var(--radius);
}

header {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
}

h2 {
    margin-right: auto;
    font-size: 20px;
    font-weight: 600;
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
