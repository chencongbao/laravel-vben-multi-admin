<script setup lang="ts">
import RecordId from "./components/list/RecordId.vue";
const recordId = ref("");
import { locked, me } from "./session";
import { $t, $te } from "@vben/locales";
import Drawer from "./PanelDrawer.vue";
import { ListField, ListPage, ListTable, exportCurrentPage } from "./components/list";
import { Eye } from "@vben/icons";
import { onMounted, onBeforeUnmount, ref, computed } from "vue";
import { Alert, Button, Input, InputPassword, Select, Tag } from "ant-design-vue";

type Tab = "security" | "devices" | "login" | "operation";
type Factor = { enabled: boolean; required: boolean; revision: number };
type Pending = { qr: string; challenge: string; expires_in: number };
type Row = {
    description?: string;
    table_label?: string;
    changes?: { field: string; before: string; after: string }[];
    timeline?: { id: number; created_at: string; description: string }[];
    id?: string;
    trace?: string;
    panel?: string;
    organization?: string;
    username?: string;
    historical_name?: boolean;
    target_account?: string;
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
    source?: string;
    logTitle?: string;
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
const rootOnly = ref("");
const blocked = ref(false);
const items = ref<Row[]>([]),
    page = ref(1),
    size = ref(20),
    canExport = ref(false),
    more = ref(false),
    applied = ref(""),
    total = ref(0),
    days = ref(7),
    result = ref(""),
    account = ref(""),
    trace = ref("");
const loginName = ref(""),
    ip = ref(""),
    method = ref(""),
    endpoint = ref(""),
    from = ref(""),
    to = ref("");
const utcNow = () => new Date().toISOString().slice(0, 16);
const device = computed(() => props.tab === "devices");
function clientName(value?: string) {
    return value?.replace("其他", $t("business.other")).replace("客户端", $t("business.client"));
}
function permissionName(id?: string) {
    if (!id) return "—";
    const key = "permission." + id.split(".").slice(1).join("_");
    return $te(key) ? $t(key) + " · " + id : id;
}
const names = computed(() => ({
    security: $t("business.googleTwoFactorAuthentication"),
    devices: props.allDevices ? $t("business.memberDevices") : $t("business.devices"),
    login: $t("business.loginLogs"),
    operation: $t("business.operationLogs"),
}));
const statuses = computed(() => [
    { value: "", label: $t("business.allResults") },
    ...(props.tab === "login" ? [{ value: "pending", label: $t("business.otpPending") }] : []),
    { value: "success", label: $t("business.success") },
    { value: "denied", label: $t("business.denied") },
    { value: "error", label: $t("business.error") },
]);
const labels = computed<Record<string, string>>(() => ({
    session: $t("business.sessionID"),
    before: $t("business.before"),
    after: $t("business.after"),
    target: $t("business.target"),
    export: $t("business.exportAudit"),
    target_panel: $t("business.targetPanel"),
    page_size: $t("business.page"),
    log_source: $t("business.logSource"),
    target_account: $t("business.targetAccount"),
    roles: $t("business.roleIDs"),
    user_type: $t("business.accountType"),
    revision: $t("business.authorizationRevision"),
    count: $t("business.rowsReturned"),
    page: $t("business.page"),
    total: $t("business.totalCount"),
    resource: $t("business.resource"),
    totp: $t("business.twoFactorAuthentication"),
    revoked: $t("business.sessionsRevoked"),
    scope: $t("business.accessScope"),
}));
const columns = computed(() =>
    device.value
        ? [
              { title: $t("business.device"), key: "client" },
              { title: $t("business.account"), dataIndex: "account" },
              { title: $t("business.network"), dataIndex: "network" },
              { title: $t("business.signInTime"), dataIndex: "started" },
              { title: $t("business.lastActive"), dataIndex: "seen" },
              { title: $t("business.actions"), key: "actions" },
          ]
        : [
              { title: $t("business.time") + " (UTC)", dataIndex: "created_at", width: 175 },
              ...(props.source
                  ? [{ title: $t("business.logOrganization"), dataIndex: "organization" }]
                  : []),
              { title: $t("business.username"), key: "loginName", width: 130 },
              { title: $t("business.accountID"), key: "actor", width: 94 },
              { title: $t("business.activityDescription"), dataIndex: "description", width: 365 },
              { title: $t("business.request"), key: "request" },
              { title: $t("business.result"), key: "status" },
              { title: $t("business.network"), dataIndex: "ip" },
              { title: $t("business.latency"), key: "duration", width: 86 },
              { title: $t("business.actions"), key: "actions", width: 88, fixed: "right" as const },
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
        if (alive) error.value = e instanceof Error ? e.message : $t("business.actionFailed");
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
    try {
        const out = await props.api<{ items: Row[]; total: number; can_export?: boolean }>(
            listUrl(),
        );
        if (alive) {
            blocked.value = false;
            items.value = out.items;
            total.value = out.total;
            canExport.value = !!out.can_export;
            const last = Math.max(1, Math.ceil(out.total / size.value));
            if (page.value > last) {
                page.value = last;
                await read();
            }
        }
    } catch (e) {
        blocked.value = [401, 403, 423].includes(Number((e as { status?: number })?.status));
        items.value = [];
        total.value = 0;
        canExport.value = false;
        throw e;
    }
}
function listUrl() {
    const params = new URLSearchParams(applied.value);
    params.set("page", String(page.value));
    if (!device.value) params.set("page_size", String(size.value));
    return (
        (device.value ? (props.allDevices ? "devices" : "profile/devices") : "logs/" + props.tab) +
        "?" +
        params
    );
}
function search() {
    if (busy.value) return;
    void run(async () => {
        const params = new URLSearchParams();
        if (recordId.value.trim()) params.set("id", recordId.value.trim());
        if (!device.value) {
            if (rootOnly.value && !props.source && me.value?.super_admin)
                params.set("root_only", "1");
            if (props.source) params.set("source", props.source);
            if (days.value === 0) {
                if (!from.value || !to.value || from.value > to.value)
                    throw new Error($t("business.invalidLogDates"));
                params.set("start_time", from.value.replace("T", " ") + ":00");
                params.set("end_time", to.value.replace("T", " ") + ":59");
            } else params.set("days", String(days.value));
            if (loginName.value.trim()) params.set("username", loginName.value.trim());
            if (ip.value.trim()) params.set("ip", ip.value.trim());
            if (method.value) params.set("method", method.value);
            if (endpoint.value.trim()) params.set("endpoint", endpoint.value.trim());
            if (result.value) params.set("result", result.value);
            if (account.value.trim()) params.set("account", account.value.trim());
            if (trace.value.trim()) params.set("trace", trace.value.trim());
        }

        applied.value = params.toString();
        page.value = 1;
        await read();
    });
}
function reset() {
    rootOnly.value = "";
    recordId.value = "";
    days.value = 7;
    loginName.value =
        ip.value =
        method.value =
        endpoint.value =
        from.value =
        to.value =
        result.value =
        account.value =
        trace.value =
            "";
    search();
}
function paginate(p: number, n: number) {
    page.value = p;
    size.value = n;
    void run(read);
}
const reload = () => run(read);
async function download() {
    await exportCurrentPage(
        props.api,
        listUrl(),
        items.value.map((r) => r.trace!),
        names.value[props.tab],
        {
            created_at: $t("business.time") + " (UTC)",
            username: $t("business.username"),
            account: $t("business.accountID"),
            method: $t("business.httpMethod"),
            description: $t("business.activityDescription"),
            endpoint: $t("business.request"),
            status: $t("business.result"),
            reason: $t("business.statusReason"),
            ip: $t("business.network"),
            duration_ms: $t("business.latency") + " (ms)",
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
        password.value = "";
        if (pending.value || factor.value.enabled) {
            const body = pending.value
                ? { challenge: pending.value.challenge, otp: otp.value }
                : { ...auth, otp: otp.value };
            otp.value = "";
            await props.api(pending.value ? "security/confirm" : "security/disable", body);
            clearSensitive();
            emit("signedOut", $t("business.securityUpdatedSessionsRevokedWaitFor"));
        } else {
            const challenge = await props.api<Pending>("security/start", auth);
            if (!alive) return;
            pending.value = challenge;
            timer = setTimeout(() => {
                clearSensitive();
                error.value = $t("business.qrCodeExpiredGenerateANew");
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
        message.value = $t("business.sessionRevoked");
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
            "logs/" +
                props.tab +
                "?" +
                (props.source ? "source=" + encodeURIComponent(props.source) + "&" : "") +
                (new URLSearchParams(applied.value).has("root_only") ? "root_only=1&" : "") +
                "trace=" +
                encodeURIComponent(row.trace ?? ""),
        );
        if (!details.items[0]) throw new Error($t("business.recordUnavailable"));
        if (alive) selected.value = details.items[0];
    });
}
</script>
<template>
    <section :class="{ security: tab === 'security' }">
        <div v-if="tab === 'security'" class="heading">
            <h2>
                {{
                    tab === "security" || (tab === "devices" && !allDevices)
                        ? names[tab]
                        : $t(logTitle || "menu." + tab)
                }}
            </h2>
            <Button v-if="!pending" :loading="busy" @click="search">{{
                $t("business.refresh")
            }}</Button>
        </div>
        <Alert v-if="error" show-icon type="error" :message="error" />
        <Alert v-if="message" show-icon type="success" :message="message" />
        <template v-if="tab === 'security'">
            <form v-if="factor" @submit.prevent="submit">
                <div>
                    <Tag :color="factor.enabled ? 'green' : 'orange'">{{
                        factor.enabled ? $t("business.active") : $t("business.inactive")
                    }}</Tag
                    >{{
                        factor.required
                            ? $t("business.twoFactorAuthenticationIsRequired")
                            : $t("business.onceEnabledSignInWithYour")
                    }}
                </div>
                <template v-if="pending">
                    <p>
                        {{ $t("business.scanWithGoogleAuthenticatorAndEnter") }}
                    </p>
                    <img
                        :src="pending.qr"
                        :alt="$t('business.googleAuthenticatorQRCode')"
                        width="240"
                        height="240"
                    />
                </template>
                <template v-else-if="!factor.enabled || !factor.required">
                    <label
                        >{{ $t("business.confirmAccountPassword")
                        }}<InputPassword
                            v-model:value="password"
                            autocomplete="current-password"
                            required
                    /></label>
                </template>
                <template v-if="!factor.required || !factor.enabled">
                    <label v-if="pending || factor.enabled"
                        >{{ $t("business.oneTimeCode")
                        }}<Input
                            v-model:value="otp"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            pattern="[0-9]{6}"
                            :maxlength="6"
                            required
                    /></label>
                    <p>{{ $t("business.changingTwoFactorAuthenticationSignsOut") }}</p>
                    <Button
                        type="primary"
                        :danger="factor.enabled"
                        html-type="submit"
                        :loading="busy"
                        >{{
                            pending
                                ? $t("business.confirm")
                                : factor.enabled
                                  ? $t("business.verifyAndDisable")
                                  : $t("business.generateQRCode")
                        }}</Button
                    >
                    <Button v-if="pending" :disabled="busy" @click="clearSensitive">{{
                        $t("business.closeQRCode")
                    }}</Button>
                </template>
            </form>
        </template>
        <template v-else>
            <ListPage
                :title="device ? names[tab] : $t(logTitle || 'menu.' + tab)"
                :busy="busy"
                :page="page"
                :page-size="size"
                :fixed-size="device"
                :total="total"
                :failed="!!error"
                :paused="locked || blocked || !!selected"
                :reload="reload"
                :download="download"
                :can-export="canExport"
                @search="search"
                @change="paginate"
                @reset="reset"
            >
                <template #filters
                    ><RecordId v-model="recordId" /><template v-if="!device">
                        <ListField :label="$t('business.username')"
                            ><Input
                                v-model:value="loginName"
                                allow-clear
                                :placeholder="$t('business.username')"
                                :maxlength="128"
                        /></ListField>
                        <ListField
                            v-if="me?.super_admin && !source"
                            wide
                            :label="$t('business.logRange')"
                        >
                            <Select
                                v-model:value="rootOnly"
                                :options="[
                                    { value: '', label: $t('business.visibleLogs') },
                                    { value: '1', label: $t('business.rootLogs') },
                                ]"
                            />
                        </ListField>
                        <ListField :label="$t('business.result')"
                            ><Select v-model:value="result" :options="statuses"
                        /></ListField>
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
                                                  : $t('business.last') + n + $t('business.days'),
                                    }))
                                "
                            />
                        </ListField>
                        <template v-if="days === 0">
                            <ListField :label="$t('business.startDate')" wide
                                ><Input
                                    type="datetime-local"
                                    required
                                    v-model:value="from"
                                    :max="utcNow()"
                            /></ListField>
                            <ListField :label="$t('business.endDate')" wide
                                ><Input
                                    type="datetime-local"
                                    required
                                    v-model:value="to"
                                    :min="from"
                                    :max="utcNow()"
                            /></ListField>
                        </template>
                        <Button type="link" :aria-expanded="more" @click="more = !more">{{
                            $t(more ? "business.lessFilters" : "business.moreFilters")
                        }}</Button>
                        <template v-if="more">
                            <ListField :label="$t('business.sourceIp')"
                                ><Input v-model:value="ip" allow-clear :maxlength="45"
                            /></ListField>
                            <ListField :label="$t('business.httpMethod')"
                                ><Select
                                    v-model:value="method"
                                    :options="[
                                        { value: '', label: $t('business.allMethods') },
                                        { value: 'GET', label: 'GET' },
                                        { value: 'POST', label: 'POST' },
                                    ]"
                            /></ListField>
                            <ListField :label="$t('business.request')" wide
                                ><Input
                                    v-model:value="endpoint"
                                    allow-clear
                                    :placeholder="$t('business.exactEndpoint')"
                                    :maxlength="150"
                            /></ListField>
                            <ListField :label="$t('business.accountID')"
                                ><Input v-model:value="account" allow-clear :maxlength="100"
                            /></ListField>
                            <ListField :label="$t('business.requestID')" wide
                                ><Input v-model:value="trace" allow-clear :maxlength="36"
                            /></ListField>
                        </template>
                    </template> </template
                ><ListTable
                    :page-key="
                        device
                            ? allDevices
                                ? 'devices'
                                : 'profile.devices'
                            : 'audit.' + (source || me?.panel) + '.' + tab
                    "
                    :columns="columns"
                    :row-key="device ? 'id' : 'trace'"
                    :data-source="items"
                    :loading="busy"
                >
                    <template #bodyCell="{ column, record: r }">
                        <template v-if="column.key === 'client'"
                            >{{ clientName(r.client) }}
                            <Tag v-if="r.current" color="blue">{{
                                $t("business.current")
                            }}</Tag></template
                        >
                        <template v-else-if="column.key === 'loginName'"
                            ><button
                                v-if="r.username"
                                class="text-primary"
                                :title="r.target_account ? $t('business.attemptOnly') : r.username"
                                @click="
                                    loginName = r.username;
                                    search();
                                "
                            >
                                {{ r.username }}</button
                            ><span v-else>—</span></template
                        >
                        <template v-else-if="column.key === 'actor'">{{
                            r.account ?? r.target_account ?? "—"
                        }}</template>
                        <template v-else-if="column.key === 'request'"
                            ><span class="text-muted-foreground">{{ r.method }}</span>
                            {{ r.endpoint }}</template
                        >
                        <template v-else-if="column.key === 'duration'"
                            >{{ r.duration_ms ?? 0 }} ms</template
                        >
                        <template v-else-if="column.key === 'status' && r.reason === 'otp_required'"
                            ><Tag color="blue">{{ $t("business.otpPending") }}</Tag></template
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
                                    r.status === 200
                                        ? $t("business.success")
                                        : (r.status ?? 0) >= 500
                                          ? $t("business.error")
                                          : $t("business.denied")
                                }}</Tag
                            ></template
                        >
                        <template v-else-if="column.key === 'actions'">
                            <Button
                                v-if="!device || (!r.current && r.revocable)"
                                :type="device ? 'link' : 'default'"
                                :danger="device"
                                :disabled="busy"
                                :aria-label="$t(device ? 'business.revoke' : 'business.details')"
                                :title="$t(device ? 'business.revoke' : 'business.details')"
                                @click="view(r as Row)"
                                ><template v-if="device">{{ $t("business.revoke") }}</template
                                ><Eye v-else :size="15" class="text-primary"
                            /></Button>
                            <span v-else>{{
                                r.current ? $t("business.currentSession") : $t("business.readOnly")
                            }}</span>
                        </template>
                    </template>
                </ListTable></ListPage
            >
            <Drawer
                :busy="busy"
                :open="!!selected"
                :title="device ? $t('business.revokeSession') : $t('business.auditDetails')"
                @close="selected = undefined"
            >
                <template v-if="selected">
                    <template v-if="device">
                        <p>
                            {{ $t("business.accountText") }}{{ selected.account }} ·
                            {{ clientName(selected.client) }} ·
                            {{ selected.network }}
                        </p>
                        <p>{{ $t("business.signInTime") }} {{ selected.started }} UTC</p>
                        <form @submit.prevent="revoke">
                            <label
                                >{{ $t("business.reasonForRevocation")
                                }}<Select
                                    v-model:value="reason"
                                    :options="[
                                        { value: 'unused', label: $t('business.noLongerUsed') },
                                        { value: 'unknown', label: $t('business.unknownDevice') },
                                        { value: 'lost', label: $t('business.lostDevice') },
                                    ]"
                            /></label>
                            <Alert v-if="error" type="error" :message="error" />
                            <Button html-type="submit" danger type="primary" :loading="busy">{{
                                $t("business.confirmRevocation")
                            }}</Button>
                        </form>
                    </template>
                    <dl v-else>
                        <dt>{{ $t("business.activityDescription") }}</dt>
                        <dd>
                            <strong>{{ selected.description }}</strong>
                        </dd>
                        <dt>{{ $t("business.activityTable") }}</dt>
                        <dd>{{ selected.table_label }}</dd>
                        <template v-if="selected.changes?.length">
                            <dt>{{ $t("business.activityDiff") }}</dt>
                            <dd>
                                <table class="audit-diff">
                                    <thead>
                                        <tr>
                                            <th>{{ $t("business.activityField") }}</th>
                                            <th>{{ $t("business.before") }}</th>
                                            <th>{{ $t("business.after") }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="change in selected.changes" :key="change.field">
                                            <th scope="row">{{ change.field }}</th>
                                            <td>{{ change.before }}</td>
                                            <td>{{ change.after }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </dd>
                        </template>
                        <dt>{{ $t("business.activityHistory") }}</dt>
                        <dd>
                            <ol v-if="selected.timeline?.length" class="audit-history">
                                <li v-for="entry in selected.timeline" :key="entry.id">
                                    <small class="text-muted-foreground"
                                        >#{{ entry.id }} · {{ entry.created_at }} UTC</small
                                    >
                                    <div>{{ entry.description }}</div>
                                </li>
                            </ol>
                            <span v-else>{{ $t("business.noHistory") }}</span>
                        </dd>
                        <dt>
                            {{ $t("business.logSource") }} / {{ $t("business.logOrganization") }}
                        </dt>
                        <dd>{{ selected.panel }} · {{ selected.organization || "—" }}</dd>
                        <dt v-if="selected.historical_name">{{ $t("business.legacyAccount") }}</dt>
                        <dt>{{ $t("business.network") }}</dt>
                        <dd>{{ selected.ip || "—" }}</dd>
                        <dt>{{ $t("business.traceID") }}</dt>
                        <dd>{{ selected.trace }}</dd>
                        <dt>{{ $t("business.timeAccount") }}</dt>
                        <dd>
                            {{ selected.created_at }} UTC · {{ selected.username || "—" }} ·
                            {{ selected.account ?? selected.target_account ?? "—" }}
                            <Tag v-if="selected.target_account" color="orange">{{
                                $t("business.attemptOnly")
                            }}</Tag>
                        </dd>
                        <dt>{{ $t("business.requestDuration") }}</dt>
                        <dd>
                            {{ selected.method }} {{ selected.endpoint }} ·
                            {{ selected.duration_ms }} ms
                        </dd>
                        <dt>{{ $t("business.statusReason") }}</dt>
                        <dd>{{ selected.status }} · {{ selected.reason }}</dd>
                        <dt>{{ $t("business.permission") }}</dt>
                        <dd>{{ permissionName(selected.permission) }}</dd>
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
.audit-diff {
    width: 100%;
    table-layout: fixed;
    text-align: left;
}
.audit-diff :is(th, td) {
    padding: 8px;
    border: 1px solid hsl(var(--border));
    overflow-wrap: anywhere;
}
.audit-diff td:first-of-type {
    background: rgb(239 68 68 / 10%);
}
.audit-diff td:last-child {
    background: rgb(16 185 129 / 12%);
}
.audit-history li {
    border-left: 2px solid hsl(var(--primary));
    padding-left: 12px;
    margin: 10px 0;
}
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
