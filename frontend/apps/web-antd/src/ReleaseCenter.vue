<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

import { Page } from '@vben/common-ui';
import { $t } from '@vben/locales';

import {
    Alert,
    Button,
    Input,
    InputPassword,
    Select,
    Table,
    Tag,
} from 'ant-design-vue';

import { ListPage, TableActions } from './components/list';
import PanelDrawer from './PanelDrawer.vue';
import { api, username } from './session';

type Action = 'publish' | 'rollback';
interface Row {
    id: string;
    name: string;
    path: string;
    brand?: string;
    enabled: boolean;
    captcha: boolean | null;
    menus: number;
    permissions: number;
    issues: string[];
    revision?: string;
    current?: null | string;
    latest?: null | string;
    previous?: null | string;
    published: string[];
    history: { action: string; at: string; version: string }[];
}
const rows = ref<Row[]>([]);
const page = ref(1);
const busy = ref(false);
const selected = ref<Row>();
const action = ref<Action>();
const target = ref<string>();
const password = ref('');
const otp = ref('');
const required = ref(false);
const error = ref('');
const done = ref(false);
const t = (key: string) => $t('business.panel' + key);
const labels: Record<string, string> = {
    build: 'Build',
    publish: 'Publish',
    rollback: 'Rollback',
    install: 'Install',
};
const options = computed(
    () =>
        selected.value?.published
            .filter((v) => v !== selected.value?.current)
            .map((value) => ({ value, label: value })) ?? [],
);
const publishable = computed(
    () =>
        selected.value?.latest &&
        !selected.value.published.includes(selected.value.latest),
);
function reset() {
    password.value = '';
    otp.value = '';
    action.value = undefined;
    target.value = undefined;
    error.value = '';
}
function choose(row?: Row) {
    reset();
    selected.value = row;
    done.value = false;
}
function prepare(mode: Action) {
    reset();
    action.value = mode;
    target.value =
        mode === 'publish'
            ? (selected.value?.latest ?? undefined)
            : options.value[0]?.value;
}
async function load() {
    if (busy.value || selected.value) return;
    busy.value = true;
    error.value = '';
    try {
        const data = await api<{ items: Row[]; otp: boolean }>(
            'manage/panels/read',
        );
        rows.value = data.items;
        required.value = data.otp;
    } catch {
        rows.value = [];
        error.value = t('Unavailable');
    } finally {
        busy.value = false;
    }
}
async function submit() {
    const row = selected.value;
    if (!row || !target.value || !action.value || busy.value) return;
    busy.value = true;
    let applied: boolean;
    try {
        await api('manage/panels/' + action.value, {
            target: row.id,
            version: target.value,
            revision: row.revision,
            login: username.value,
            password: password.value,
            ...(required.value ? { otp: otp.value } : {}),
        });
        applied = true;
    } catch {
        applied = false;
    } finally {
        busy.value = false;
        choose();
    }
    await load();
    done.value = applied;
    if (!applied) error.value = t('CheckAgain');
}
onMounted(load);
</script>
<template>
    <Page auto-content-height>
        <ListPage
            page-key="panel-center"
            :page="page"
            :page-size="10"
            fixed-size
            :total="rows.length"
            :busy="busy"
            :paused="!!selected"
            :reload="load"
            :title="$t('menu.panelCenter')"
            @change="page = $event"
        >
            <Alert v-if="error" type="error" :message="error" />
            <Alert v-if="done" type="success" :message="t('Applied')" />
            <Table
                row-key="id"
                bordered
                size="middle"
                :pagination="false"
                :scroll="{ x: 980 }"
                :data-source="rows.slice((page - 1) * 10, page * 10)"
            >
                <Table.Column :title="t('Name')">
                    <template #default="{ record }">
                        <strong>{{ record.name }}</strong>
                        <div class="text-muted-foreground">
                            {{ record.id }} · {{ record.path }}
                        </div>
                    </template>
                </Table.Column>
                <Table.Column :title="t('State')">
                    <template #default="{ record }">
                        <Tag :color="record.enabled ? 'green' : 'default'">
                            {{ t(record.enabled ? 'Enabled' : 'Disabled') }}
                        </Tag>
                    </template>
                </Table.Column>
                <Table.Column :title="t('Inspect')">
                    <template #default="{ record }">
                        <Tag
                            :color="
                                record.issues.length > 0 ? 'orange' : 'green'
                            "
                        >
                            {{
                                t(record.issues.length > 0 ? 'Check' : 'Ready')
                            }}
                        </Tag>
                    </template>
                </Table.Column>
                <Table.Column :title="t('Current')">
                    <template #default="{ record }">
                        {{ record.current || '—' }}
                    </template>
                </Table.Column>
                <Table.Column :title="t('Latest')">
                    <template #default="{ record }">
                        {{ record.latest || '—' }}
                    </template>
                </Table.Column>
                <Table.Column
                    :title="t('Action')"
                    align="center"
                    fixed="right"
                    :width="155"
                >
                    <template #default="{ record }">
                        <TableActions
                            :disabled="busy"
                            :actions="[
                                {
                                    key: 'versions',
                                    label: t('Versions'),
                                    onClick: () => choose(record),
                                },
                            ]"
                        />
                    </template>
                </Table.Column>
            </Table>
        </ListPage>
        <PanelDrawer
            :open="!!selected"
            :busy="busy"
            :title="`${selected?.name} · ${t('Versions')}`"
            @close="choose()"
        >
            <div v-if="selected" class="flex flex-col gap-4">
                <strong>{{ selected.id }} · {{ selected.path }}</strong>
                <Alert
                    v-for="issue in selected.issues"
                    :key="issue"
                    type="warning"
                    :message="$t(`business.${issue}`)"
                />
                <div>
                    {{ t('Summary') }}
                    <br />
                    {{ selected.brand || selected.name }} /
                    {{ selected.menus }} / {{ selected.permissions }}
                </div>
                <div>
                    {{ t('Captcha') }} ·
                    {{
                        selected.captcha === null
                            ? '—'
                            : t(selected.captcha ? 'Enabled' : 'Disabled')
                    }}
                </div>
                <div
                    v-for="key in ['current', 'previous', 'latest'] as const"
                    :key="key"
                >
                    <div class="text-muted-foreground">
                        {{
                            t(
                                key === 'current'
                                    ? 'Current'
                                    : key === 'previous'
                                      ? 'Previous'
                                      : 'Latest',
                            )
                        }}
                    </div>
                    <code>{{ selected[key] || '—' }}</code>
                </div>
                <div class="flex gap-2">
                    <Button
                        v-if="publishable"
                        type="primary"
                        :disabled="busy"
                        @click="prepare('publish')"
                    >
                        {{ t('Publish') }}
                    </Button>
                    <Button
                        v-if="options.length > 0"
                        danger
                        :disabled="busy"
                        @click="prepare('rollback')"
                    >
                        {{ t('Rollback') }}
                    </Button>
                    <span v-if="!publishable && options.length === 0">
                        {{ t('None') }}
                    </span>
                </div>
                <form
                    v-if="action"
                    class="flex flex-col gap-3"
                    @submit.prevent="submit"
                >
                    <Select
                        v-if="action === 'rollback'"
                        v-model:value="target"
                        :disabled="busy"
                        :options="options"
                        :placeholder="t('Choose')"
                    />
                    <strong>{{ t(labels[action]!) }} · {{ target }}</strong>
                    <InputPassword
                        v-model:value="password"
                        autocomplete="current-password"
                        :disabled="busy"
                        :placeholder="t('Password')"
                    />
                    <Input
                        v-if="required"
                        v-model:value="otp"
                        autocomplete="one-time-code"
                        :maxlength="6"
                        :disabled="busy"
                        :placeholder="t('Otp')"
                    />
                    <Button
                        html-type="submit"
                        type="primary"
                        :danger="action === 'rollback'"
                        :loading="busy"
                        :disabled="
                            !password || (required && !/^\d{6}$/.test(otp))
                        "
                    >
                        {{ t('Confirm') }}
                    </Button>
                </form>
                <strong>{{ t('History') }}</strong>
                <div v-for="(item, index) in selected.history" :key="index">
                    {{ t(labels[item.action] ?? 'Build') }} · {{ item.version }}
                    <div class="text-muted-foreground">{{ item.at }}</div>
                </div>
            </div>
        </PanelDrawer>
    </Page>
</template>
