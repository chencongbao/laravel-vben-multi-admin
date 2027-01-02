<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

import { $t } from '@vben/locales';

import { Alert, Button, Input, message, Select, Tag } from 'ant-design-vue';

import { bt, canBlock, sourceName, sources } from './blacklist';
import BlockIp from './BlockIp.vue';
import {
    BatchActions,
    ListField,
    ListPage,
    ListTable,
    TableActions,
} from './components/list';
import { accessDenied } from './components/list/latestRead';
import RecordId from './components/list/RecordId.vue';
import { useListRead } from './components/list/useListRead';
import { api, locked, me } from './session';

type Row = {
    [k: string]: unknown;
    id: number;
    ip: string;
    panel_id: string;
    reason: string;
    state: string;
    type: string;
};
const busy = ref(false);
const error = ref('');
const form = ref<{ ip?: string; release?: number; source?: string }>();
const { begin, blocked, page, size, total } = useListRead(api);

const rows = ref<Row[]>([]);
const selected = ref<(number | string)[]>([]);

const filters = ref('state=active');
const query = ref<Record<string, string>>({ state: 'active' });
const batch = computed(() => canBlock('batch') && canBlock('release'));
const eligible = (r: Row) => r.state === 'active';
const available = computed(() =>
    rows.value.filter((row) => eligible(row)).map((r) => r.id),
);
const columns = computed(() =>
    [
        'ip',
        'panel_id',
        'type',
        'state',
        'reason',
        'remark',
        'operator_id',
        'blocked_at',
        'expires_at',
        'released_at',
        'released_by',
        'release_reason',
        'actions',
    ].map((key) => ({
        key,
        title:
            key === 'actions'
                ? $t('business.actions')
                : bt(key) + (key.endsWith('_at') ? ' (UTC)' : ''),
    })),
);
const opts = (values: string[]) =>
    values.map((value) => ({ value, label: bt(value) }));
const panels = computed(() =>
    me.value?.super_admin
        ? [...sources.value, { value: '*', label: bt('global') }]
        : sources.value,
);
async function load() {
    busy.value = true;
    error.value = '';
    selected.value = [];
    const request = begin();
    try {
        const out = await request.get<{ items: Row[]; total: number }>(
            'blacklist/read?page=' +
                page.value +
                '&page_size=' +
                size.value +
                (filters.value ? '&' + filters.value : ''),
        );
        if (!request.current()) return;
        blocked.value = false;
        rows.value = out.items;
        total.value = out.total;
        if (out.items.length === 0 && page.value > 1) {
            page.value = 1;
            await load();
        }
    } catch (error_) {
        if (!request.current()) return;
        blocked.value = accessDenied(error_);
        rows.value = [];
        total.value = 0;
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
function search() {
    filters.value = new URLSearchParams(
        Object.entries(query.value).filter(([, v]) => !!v),
    ).toString();
    page.value = 1;
    void load();
}
async function release(_key: string, ids: (number | string)[], reason: string) {
    busy.value = true;
    try {
        await api('blacklist/batch', { ids, reason });
        message.success($t('business.saved'));
        await load();
    } catch (error_) {
        error.value = (error_ as Error).message;
    } finally {
        busy.value = false;
    }
}
onMounted(load);
</script>
<template>
    <ListPage
        page-key="blacklist"
        :title="$t('menu.blacklist')"
        :busy="busy"
        :paused="blocked || locked || !!form || selected.length > 0"
        :failed="!!error"
        :reload="load"
        :page="page"
        :page-size="size"
        :total="total"
        @change="
            (p, n) => {
                page = p;
                size = n;
                load();
            }
        "
        @search="search"
        @reset="
            query = { state: 'active' };
            search();
        "
    >
        <template #actions>
            <Button
                v-if="canBlock('block') && canBlock('ip')"
                @click="form = {}"
            >
                {{ bt('block') }}
            </Button>
            <BatchActions
                v-if="batch"
                v-model:selected-keys="selected"
                :available="available"
                :disabled="busy || locked"
                :actions="[
                    { key: 'release', label: bt('release'), danger: true },
                ]"
                @run="release"
            />
        </template>
        <template #filters>
            <RecordId
                :model-value="query.id ?? ''"
                @update:model-value="query.id = $event"
            />
            <ListField v-if="canBlock('ip')" label="IP">
                <Input allow-clear v-model:value="query.ip" />
            </ListField>
            <ListField :label="bt('panel_id')">
                <Select
                    allow-clear
                    v-model:value="query.panel_id"
                    :options="panels"
                />
            </ListField>
            <ListField :label="bt('state')">
                <Select
                    allow-clear
                    v-model:value="query.state"
                    :options="opts(['active', 'expired', 'released'])"
                />
            </ListField>
        </template>
        <template #advanced>
            <ListField :label="bt('type')">
                <Select
                    allow-clear
                    v-model:value="query.type"
                    :options="opts(['manual', 'auto'])"
                />
            </ListField>
            <ListField
                v-for="k in ['operator_id', 'reason', 'from', 'to']"
                :key="k"
                :label="bt(k)"
            >
                <Input
                    v-model:value="query[k]"
                    :type="['from', 'to'].includes(k) ? 'date' : 'text'"
                />
            </ListField>
        </template>
        <template #notice>
            <Alert v-if="error" type="error" :message="error" />
        </template>
        <ListTable
            page-key="blacklist"
            :columns="columns"
            :data-source="rows"
            row-key="id"
            :loading="busy"
            :selectable="batch"
            :row-selectable="eligible"
            v-model:selected-keys="selected"
        >
            <template #bodyCell="{ record: r, column: { key } }">
                <template v-if="key === 'panel_id'">
                    {{ sourceName(r.panel_id) }}
                </template>
                <Tag
                    v-else-if="key === 'state'"
                    :color="eligible(r) ? 'red' : 'default'"
                >
                    {{ bt(r.state) }}
                </Tag>
                <template v-else-if="key === 'type'">{{ bt(r.type) }}</template>
                <template v-else-if="key === 'reason' && r.type === 'auto'">
                    {{ bt('limit') }}
                </template>
                <template v-else-if="key === 'expires_at' && !r.expires_at">
                    {{ bt('time0') }}
                </template>
                <template v-else-if="key === 'actions'">
                    <TableActions
                        v-if="eligible(r) && canBlock('release')"
                        :disabled="busy"
                        :actions="[
                            {
                                key: 'release',
                                label: bt('release'),
                                onClick: () =>
                                    (form = {
                                        release: r.id,
                                        ip: r.ip,
                                        source: r.panel_id,
                                    }),
                            },
                        ]"
                    />
                    <span v-else>—</span>
                </template>
                <template v-else>{{ r[key] ?? '—' }}</template>
            </template>
        </ListTable>
    </ListPage>
    <BlockIp
        v-if="form"
        v-bind="form"
        @close="form = undefined"
        @saved="load"
    />
</template>
