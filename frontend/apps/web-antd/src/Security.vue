<script setup lang="ts">
import type { PanelApi } from './components/list/latestRead';
import type { Factor, Pending, Row, Tab } from './security/types';

import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

import { $t } from '@vben/locales';

import {
    Alert,
    Button,
    Input,
    InputPassword,
    Select,
    Tag,
    Tooltip,
} from 'ant-design-vue';

import { bt, canBlock } from './blacklist';
import BlockIp from './BlockIp.vue';
import AppModal from './components/AppModal.vue';
import {
    exportCurrentPage,
    ListField,
    ListPage,
    ListTable,
} from './components/list';
import { TableActions } from './components/list';
import { accessDenied } from './components/list/latestRead';
import RecordId from './components/list/RecordId.vue';
import { useStatistics } from './components/list/statistics';
import { useListRead } from './components/list/useListRead';
import AuditDetails from './security/AuditDetails.vue';
import { securityColumns } from './security/columns';
import { useAuditFilters } from './security/useAuditFilters';
import { locked, me } from './session';

const props = defineProps<{
    allDevices: boolean;
    api: PanelApi;
    logTitle?: string;
    source?: string;
    tab: Tab;
    username: string;
}>();
const emit = defineEmits<{ signedOut: [message: string] }>();
const { source: statsSource, publish: publishStats } = useStatistics();

const {
    recordId,
    rootOnly,
    account,
    days,
    result,
    trace,
    endpoint,
    from,
    ip,
    loginName,
    method,
    to,
    utcNow,
    serialize,
    clearFilters,
} = useAuditFilters();
const busy = ref(false);
const error = ref('');
const factor = ref<Factor>();
const message = ref('');
const otp = ref('');
const password = ref('');
const pending = ref<Pending>();
const reason = ref('unused');
const selected = ref<Row>();
const { begin, page, size, total, blocked } = useListRead(props.api);

const applied = ref('');
const canExport = ref(false);
const items = ref<Row[]>([]);

const device = computed(() => props.tab === 'devices');
function clientName(value?: string) {
    return value
        ?.replace('其他', $t('business.other'))
        .replace('客户端', $t('business.client'));
}
const names = computed(() => ({
    security: $t('business.googleTwoFactorAuthentication'),
    devices: props.allDevices
        ? $t('business.memberDevices')
        : $t('business.devices'),
    login: $t('business.loginLogs'),
    operation: $t('business.operationLogs'),
}));
const statuses = computed(() => [
    { value: '', label: $t('business.allResults') },
    ...(props.tab === 'login'
        ? [{ value: 'pending', label: $t('business.otpPending') }]
        : []),
    { value: 'success', label: $t('business.success') },
    { value: 'denied', label: $t('business.denied') },
    { value: 'error', label: $t('business.error') },
]);
const blockRow = ref<Row>();
const columns = computed(() => securityColumns(props.tab, props.source));
let alive = true;
let timer: ReturnType<typeof setTimeout> | undefined;
function clearSensitive() {
    clearTimeout(timer);
    pending.value = undefined;
    otp.value = '';
    password.value = '';
}
onBeforeUnmount(() => {
    alive = false;
    clearSensitive();
});
async function run(fn: () => Promise<void>) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    message.value = '';
    try {
        await fn();
    } catch (error_) {
        if (alive)
            error.value =
                error_ instanceof Error
                    ? error_.message
                    : $t('business.actionFailed');
    } finally {
        busy.value = false;
    }
}
async function read(paging = false) {
    const request = begin();
    selected.value = undefined;
    if (props.tab === 'security') {
        const status = await request.get<Factor>('security/status');
        if (request.current()) factor.value = status;
        return;
    }
    try {
        const out = await request.get<{
            can_export?: boolean;
            items: Row[];
            total: number;
        }>(
            listUrl() +
                (props.tab === 'login' && canBlock('ip') ? '&full_ip=1' : ''),
        );
        if (alive && request.current()) {
            blocked.value = false;
            items.value = out.items;
            total.value = out.total;
            canExport.value = !!out.can_export;
            if (!device.value) publishStats(props.tab, listUrl(), paging);
            const last = Math.max(1, Math.ceil(out.total / size.value));
            if (page.value > last) {
                page.value = last;
                await read();
            }
        }
    } catch (error_) {
        if (!request.current()) return;
        blocked.value = accessDenied(error_);
        items.value = [];
        total.value = 0;
        statsSource.value = undefined;
        canExport.value = false;
        throw error_;
    }
}
function listUrl() {
    const params = new URLSearchParams(applied.value);
    params.set('page', String(page.value));
    if (!device.value) params.set('page_size', String(size.value));
    const devices = props.allDevices ? 'devices' : 'profile/devices';
    return (device.value ? devices : 'logs/' + props.tab) + '?' + params;
}
function search() {
    if (busy.value) return;
    void run(async () => {
        applied.value = serialize(device.value, props.source);
        page.value = 1;
        await read();
    });
}
function reset() {
    clearFilters();
    search();
}
function paginate(p: number, n: number) {
    page.value = p;
    size.value = n;
    void run(() => read(true));
}
const reload = () => run(read);
async function download() {
    await exportCurrentPage(
        props.api,
        listUrl(),
        items.value.map((r) => r.trace!),
        names.value[props.tab],
        {
            created_at: $t('business.time') + ' (UTC)',
            username: $t('business.username'),
            account: $t('business.accountID'),
            method: $t('business.httpMethod'),
            description: $t('business.activityDescription'),
            endpoint: $t('business.request'),
            status: $t('business.result'),
            reason: $t('business.statusReason'),
            ip: $t('business.network'),
            duration_ms: $t('business.latency') + ' (ms)',
        },
    );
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
        password.value = '';
        if (pending.value || factor.value.enabled) {
            const body = pending.value
                ? { challenge: pending.value.challenge, otp: otp.value }
                : { ...auth, otp: otp.value };
            otp.value = '';
            await props.api(
                pending.value ? 'security/confirm' : 'security/disable',
                body,
            );
            clearSensitive();
            emit(
                'signedOut',
                $t('business.securityUpdatedSessionsRevokedWaitFor'),
            );
        } else {
            const challenge = await props.api<Pending>('security/start', auth);
            if (!alive) return;
            pending.value = challenge;
            timer = setTimeout(() => {
                clearSensitive();
                error.value = $t('business.qrCodeExpiredGenerateANew');
            }, challenge.expires_in * 1000);
        }
    });
}
async function revoke() {
    await run(async () => {
        if (!selected.value) return;
        await props.api(
            props.allDevices ? 'devices/revoke' : 'profile/devices/revoke',
            {
                id: selected.value.id,
                reason: reason.value,
            },
        );
        selected.value = undefined;
        page.value = 1;
        await read();
        message.value = $t('business.sessionRevoked');
    });
}
function view(row: Row) {
    reason.value = 'unused';
    if (device.value) {
        selected.value = row;
        return;
    }
    void run(async () => {
        const details = await props.api<{ items: Row[] }>(
            'logs/' +
                props.tab +
                '?' +
                (props.source
                    ? 'source=' + encodeURIComponent(props.source) + '&'
                    : '') +
                (new URLSearchParams(applied.value).has('root_only')
                    ? 'root_only=1&'
                    : '') +
                'trace=' +
                encodeURIComponent(row.trace ?? ''),
        );
        if (!details.items[0])
            throw new Error($t('business.recordUnavailable'));
        if (alive) selected.value = details.items[0];
    });
}
const listKey = computed(() => {
    if (device.value) return props.allDevices ? 'devices' : 'profile.devices';
    return 'audit.' + (props.source || me.value?.panel) + '.' + props.tab;
});
</script>
<template>
    <BlockIp
        v-if="blockRow"
        :ip="blockRow.ip"
        :log-id="Number(blockRow.id)"
        :source="source || 'admin'"
        @close="blockRow = undefined"
        @saved="reload"
    />
    <section :class="{ security: tab === 'security' }">
        <div v-if="tab === 'security'" class="heading">
            <h2>
                {{
                    tab === 'security' || (tab === 'devices' && !allDevices)
                        ? names[tab]
                        : $t(logTitle || `menu.${tab}`)
                }}
            </h2>
            <Button v-if="!pending" :loading="busy" @click="search">
                {{ $t('business.refresh') }}
            </Button>
        </div>
        <Alert v-if="error" show-icon type="error" :message="error" />
        <Alert v-if="message" show-icon type="success" :message="message" />
        <template v-if="tab === 'security'">
            <form v-if="factor" @submit.prevent="submit">
                <div>
                    <Tag :color="factor.enabled ? 'green' : 'orange'">
                        {{
                            factor.enabled
                                ? $t('business.active')
                                : $t('business.inactive')
                        }}
                    </Tag>
                    {{
                        factor.required
                            ? $t('business.twoFactorAuthenticationIsRequired')
                            : $t('business.onceEnabledSignInWithYour')
                    }}
                </div>
                <template v-if="pending">
                    <p>
                        {{ $t('business.scanWithGoogleAuthenticatorAndEnter') }}
                    </p>
                    <img
                        :src="pending.qr"
                        :alt="$t('business.googleAuthenticatorQRCode')"
                        width="240"
                        height="240"
                    />
                </template>
                <template v-else-if="!factor.enabled || !factor.required">
                    <label>
                        {{ $t('business.confirmAccountPassword') }}
                        <InputPassword
                            v-model:value="password"
                            autocomplete="current-password"
                            required
                        />
                    </label>
                </template>
                <template v-if="!factor.required || !factor.enabled">
                    <label v-if="pending || factor.enabled">
                        {{ $t('business.oneTimeCode') }}
                        <Input
                            v-model:value="otp"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            pattern="[0-9]{6}"
                            :maxlength="6"
                            required
                        />
                    </label>
                    <p>
                        {{
                            $t(
                                'business.changingTwoFactorAuthenticationSignsOut',
                            )
                        }}
                    </p>
                    <Button
                        type="primary"
                        :danger="factor.enabled"
                        html-type="submit"
                        :loading="busy"
                    >
                        {{
                            pending
                                ? $t('business.confirm')
                                : factor.enabled
                                  ? $t('business.verifyAndDisable')
                                  : $t('business.generateQRCode')
                        }}
                    </Button>
                    <Button
                        v-if="pending"
                        :disabled="busy"
                        @click="clearSensitive"
                    >
                        {{ $t('business.closeQRCode') }}
                    </Button>
                </template>
            </form>
        </template>
        <template v-else>
            <ListPage
                :statistics="statsSource"
                :page-key="listKey"
                :title="device ? names[tab] : $t(logTitle || `menu.${tab}`)"
                :busy="busy"
                :page="page"
                :page-size="size"
                :fixed-size="device"
                :total="total"
                :failed="!!error"
                :paused="locked || blocked || !!selected || !!blockRow"
                :reload="reload"
                :download="download"
                :can-export="canExport"
                @search="search"
                @change="paginate"
                @reset="reset"
            >
                <template #filters>
                    <RecordId v-model="recordId" />
                    <template v-if="!device">
                        <ListField :label="$t('business.username')">
                            <Input
                                v-model:value="loginName"
                                allow-clear
                                :placeholder="$t('business.username')"
                                :maxlength="128"
                            />
                        </ListField>
                    </template>
                </template>
                <template v-if="!device" #advanced>
                    <ListField
                        v-if="me?.super_admin && !source"
                        :label="$t('business.logRange')"
                    >
                        <Select
                            v-model:value="rootOnly"
                            :options="[
                                {
                                    value: '',
                                    label: $t('business.visibleLogs'),
                                },
                                { value: '1', label: $t('business.rootLogs') },
                            ]"
                        />
                    </ListField>
                    <ListField :label="$t('business.result')">
                        <Select v-model:value="result" :options="statuses" />
                    </ListField>
                    <ListField :label="$t('business.period')">
                        <Select
                            v-model:value="days"
                            :options="
                                [1, 7, 30, 0].map((n) => ({
                                    value: n,
                                    label:
                                        n === 0
                                            ? $t('business.customDates')
                                            : n === 1
                                              ? $t('business.lastDay')
                                              : $t('business.last') +
                                                n +
                                                $t('business.days'),
                                }))
                            "
                        />
                    </ListField>
                    <template v-if="days === 0">
                        <ListField :label="$t('business.startDate')">
                            <Input
                                type="datetime-local"
                                required
                                v-model:value="from"
                                :max="utcNow()"
                            />
                        </ListField>
                        <ListField :label="$t('business.endDate')">
                            <Input
                                type="datetime-local"
                                required
                                v-model:value="to"
                                :min="from"
                                :max="utcNow()"
                            />
                        </ListField>
                    </template>
                    <ListField :label="$t('business.sourceIp')">
                        <Input v-model:value="ip" allow-clear :maxlength="45" />
                    </ListField>
                    <ListField :label="$t('business.httpMethod')">
                        <Select
                            v-model:value="method"
                            :options="[
                                { value: '', label: $t('business.allMethods') },
                                { value: 'GET', label: 'GET' },
                                { value: 'POST', label: 'POST' },
                            ]"
                        />
                    </ListField>
                    <ListField :label="$t('business.request')">
                        <Input
                            v-model:value="endpoint"
                            allow-clear
                            :placeholder="$t('business.exactEndpoint')"
                            :maxlength="150"
                        />
                    </ListField>
                    <ListField :label="$t('business.accountID')">
                        <Input
                            v-model:value="account"
                            allow-clear
                            :maxlength="100"
                        />
                    </ListField>
                    <ListField :label="$t('business.requestID')">
                        <Input
                            v-model:value="trace"
                            allow-clear
                            :maxlength="36"
                        />
                    </ListField>
                </template>
                <ListTable
                    :page-key="listKey"
                    :columns="columns"
                    :row-key="device ? 'id' : 'trace'"
                    :data-source="items"
                    :loading="busy"
                >
                    <template #bodyCell="{ column, record: r }">
                        <template v-if="column.key === 'client'">
                            {{ clientName(r.client) }}
                            <Tag v-if="r.current" color="blue">
                                {{ $t('business.current') }}
                            </Tag>
                        </template>
                        <template v-else-if="column.key === 'loginName'">
                            <button
                                v-if="r.username"
                                class="text-primary"
                                :title="
                                    r.target_account
                                        ? $t('business.attemptOnly')
                                        : r.username
                                "
                                @click="
                                    loginName = r.username;
                                    search();
                                "
                            >
                                {{ r.username
                                }}{{
                                    tab === 'login' && r.account
                                        ? ` (#${r.account})`
                                        : ''
                                }}
                            </button>
                            <span v-else>—</span>
                        </template>
                        <template v-else-if="column.key === 'actor'">
                            {{ r.account ?? r.target_account ?? '—' }}
                        </template>
                        <template v-else-if="column.key === 'request'">
                            <span class="text-muted-foreground">
                                {{ r.method }}
                            </span>
                            {{ r.endpoint }}
                        </template>
                        <template v-else-if="column.key === 'duration'">
                            {{ r.duration_ms ?? 0 }} ms
                        </template>
                        <template
                            v-else-if="
                                column.key === 'status' &&
                                r.reason === 'otp_required'
                            "
                        >
                            <Tag color="blue">
                                {{ $t('business.otpPending') }}
                            </Tag>
                        </template>
                        <template v-else-if="column.key === 'status'">
                            <Tag
                                :color="
                                    r.status === 200
                                        ? 'green'
                                        : (r.status ?? 0) >= 500
                                          ? 'red'
                                          : 'orange'
                                "
                            >
                                {{ r.status }} ·
                                {{
                                    r.status === 200
                                        ? $t('business.success')
                                        : (r.status ?? 0) >= 500
                                          ? $t('business.error')
                                          : $t('business.denied')
                                }}
                            </Tag>
                        </template>
                        <template v-else-if="column.key === 'actions'">
                            <template v-if="tab === 'login'">
                                <Tooltip
                                    v-if="r.ip_block && canBlock('read')"
                                    :trigger="['hover', 'focus', 'click']"
                                >
                                    <template v-if="r.ip_block.reason" #title>
                                        <div class="break-words">
                                            {{ bt('reason') }} ·
                                            {{
                                                r.ip_block.type === 'auto'
                                                    ? bt('limit')
                                                    : r.ip_block.reason
                                            }}
                                        </div>
                                        <div>
                                            {{ bt('expires_at') }} ·
                                            {{
                                                r.ip_block.expires_at
                                                    ? `${r.ip_block.expires_at} UTC`
                                                    : bt('time0')
                                            }}
                                        </div>
                                    </template>
                                    <Tag
                                        tabindex="0"
                                        :color="
                                            r.ip_block.type === 'manual'
                                                ? 'red'
                                                : 'orange'
                                        "
                                        style="margin: 0"
                                    >
                                        {{
                                            bt(
                                                r.ip_block.type === 'manual'
                                                    ? 'manual_status'
                                                    : 'auto_status',
                                            )
                                        }}
                                    </Tag>
                                </Tooltip>
                                <TableActions
                                    v-else-if="
                                        r.endpoint === 'login' &&
                                        r.can_block &&
                                        canBlock('read') &&
                                        canBlock('block')
                                    "
                                    :disabled="busy"
                                    :actions="[
                                        {
                                            key: 'block',
                                            label: bt('block'),
                                            danger: true,
                                            onClick: () =>
                                                (blockRow = r as Row),
                                        },
                                    ]"
                                />
                                <span v-else>—</span>
                            </template>
                            <TableActions
                                v-else-if="
                                    !device || (!r.current && r.revocable)
                                "
                                :disabled="busy"
                                :actions="[
                                    {
                                        key: device ? 'revoke' : 'view',
                                        label: $t(
                                            device
                                                ? 'business.revoke'
                                                : 'business.actionView',
                                        ),
                                        danger: device,
                                        onClick: () => view(r as Row),
                                    },
                                ]"
                            />
                            <span v-else>
                                {{
                                    r.current
                                        ? $t('business.currentSession')
                                        : $t('business.readOnly')
                                }}
                            </span>
                        </template>
                    </template>
                </ListTable>
            </ListPage>
            <AppModal
                :footer="false"
                size="medium"
                fullscreen
                :loading="busy"
                :open="!!selected"
                :title="
                    device
                        ? $t('business.revokeSession')
                        : $t('business.auditDetails')
                "
                @close="selected = undefined"
            >
                <template v-if="selected">
                    <template v-if="device">
                        <p>
                            {{ $t('business.accountText')
                            }}{{ selected.account }} ·
                            {{ clientName(selected.client) }} ·
                            {{ selected.network }}
                        </p>
                        <p>
                            {{ $t('business.signInTime') }}
                            {{ selected.started }} UTC
                        </p>
                        <form @submit.prevent="revoke">
                            <label>
                                {{ $t('business.reasonForRevocation') }}
                                <Select
                                    v-model:value="reason"
                                    :options="[
                                        {
                                            value: 'unused',
                                            label: $t('business.noLongerUsed'),
                                        },
                                        {
                                            value: 'unknown',
                                            label: $t('business.unknownDevice'),
                                        },
                                        {
                                            value: 'lost',
                                            label: $t('business.lostDevice'),
                                        },
                                    ]"
                                />
                            </label>
                            <Alert v-if="error" type="error" :message="error" />
                            <Button
                                html-type="submit"
                                danger
                                type="primary"
                                :loading="busy"
                            >
                                {{ $t('business.confirmRevocation') }}
                            </Button>
                        </form>
                    </template>
                    <AuditDetails v-else :selected="selected" />
                </template>
            </AppModal>
        </template>
    </section>
</template>
<style scoped>
.security {
    padding: 26px;
    margin-top: 12px;
    background: hsl(var(--card));
    border-radius: var(--radius);
}

.heading,
footer,
.filters {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
}

h2 {
    font-size: 21px;
    font-weight: 600;
}

p,
dt,
footer {
    margin: 16px 0;
    line-height: 1.65;
    color: hsl(var(--muted-foreground));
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
    width: 145px;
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
