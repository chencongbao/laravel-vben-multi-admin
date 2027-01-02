<script setup lang="ts">
import type { Row } from './types';

import { computed } from 'vue';

import { $t, $te } from '@vben/locales';

import { Tag } from 'ant-design-vue';
defineProps<{ selected: Row }>();
const labels = computed<Record<string, string>>(() => ({
    session: $t('business.sessionID'),
    before: $t('business.before'),
    after: $t('business.after'),
    target: $t('business.target'),
    export: $t('business.exportAudit'),
    target_panel: $t('business.targetPanel'),
    page_size: $t('business.page'),
    log_source: $t('business.logSource'),
    target_account: $t('business.targetAccount'),
    roles: $t('business.roleIDs'),
    user_type: $t('business.accountType'),
    revision: $t('business.authorizationRevision'),
    count: $t('business.rowsReturned'),
    page: $t('business.page'),
    total: $t('business.totalCount'),
    resource: $t('business.resource'),
    totp: $t('business.twoFactorAuthentication'),
    revoked: $t('business.sessionsRevoked'),
    scope: $t('business.accessScope'),
}));
function permissionName(id?: string) {
    if (!id) return '—';
    const key = 'permission.' + id.split('.').slice(1).join('_');
    return $te(key) ? $t(key) + ' · ' + id : id;
}
</script>
<template>
    <dl>
        <dt>{{ $t('business.activityDescription') }}</dt>
        <dd>
            <strong>{{ selected.description }}</strong>
        </dd>
        <template v-if="selected.target_name">
            <dt>{{ $t('business.auditTargetName') }}</dt>
            <dd>{{ selected.target_name }}</dd>
        </template>
        <dt>{{ $t('business.auditAction') }}</dt>
        <dd>
            <code>{{ selected.action_key }}</code>
        </dd>
        <template v-if="selected.note">
            <dt>{{ $t('business.auditNote') }}</dt>
            <dd>
                {{
                    selected.note === '***'
                        ? $t('business.auditMasked')
                        : selected.note
                }}
            </dd>
        </template>
        <dt>{{ $t('business.activityTable') }}</dt>
        <dd>{{ selected.table_label }}</dd>
        <template v-if="selected.changes?.length">
            <dt>
                {{ $t('business.activityDiff') }}
                <Tag color="blue">
                    {{ selected.changes.length }}
                </Tag>
            </dt>
            <dd>
                <table class="audit-diff">
                    <thead>
                        <tr>
                            <th>
                                {{ $t('business.activityField') }}
                            </th>
                            <th>{{ $t('business.before') }}</th>
                            <th>{{ $t('business.after') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="change in selected.changes"
                            :key="change.key ?? change.field"
                        >
                            <th scope="row">
                                {{ change.field }}
                                <Tag v-if="change.masked" color="orange">
                                    {{ $t('business.auditMasked') }}
                                </Tag>
                                <small
                                    v-if="change.relation"
                                    class="block text-muted-foreground"
                                >
                                    {{ $t('business.auditNames') }}
                                </small>
                            </th>
                            <td>{{ change.before }}</td>
                            <td>{{ change.after }}</td>
                        </tr>
                    </tbody>
                </table>
            </dd>
        </template>
        <dt>{{ $t('business.activityHistory') }}</dt>
        <dd>
            <ol v-if="selected.timeline?.length" class="audit-history">
                <li v-for="entry in selected.timeline" :key="entry.id">
                    <small class="text-muted-foreground">
                        #{{ entry.id }} · {{ entry.created_at }} UTC
                    </small>
                    <div>{{ entry.description }}</div>
                </li>
            </ol>
            <span v-else>{{ $t('business.noHistory') }}</span>
        </dd>
        <dt>
            {{ $t('business.logSource') }} /
            {{ $t('business.logOrganization') }}
        </dt>
        <dd>
            {{ selected.panel }} ·
            {{ selected.organization || '—' }}
        </dd>
        <dt v-if="selected.historical_name">
            {{ $t('business.legacyAccount') }}
        </dt>
        <dt>{{ $t('business.network') }}</dt>
        <dd>{{ selected.ip || '—' }}</dd>
        <dt>{{ $t('business.traceID') }}</dt>
        <dd>{{ selected.trace }}</dd>
        <dt>{{ $t('business.timeAccount') }}</dt>
        <dd>
            {{ selected.created_at }} UTC · {{ selected.username || '—' }} ·
            {{ selected.account ?? selected.target_account ?? '—' }}
            <Tag v-if="selected.target_account" color="orange">
                {{ $t('business.attemptOnly') }}
            </Tag>
        </dd>
        <dt>{{ $t('business.requestDuration') }}</dt>
        <dd>
            {{ selected.method }} {{ selected.endpoint }} ·
            {{ selected.duration_ms }} ms
        </dd>
        <dt>{{ $t('business.statusReason') }}</dt>
        <dd>{{ selected.status }} · {{ selected.reason }}</dd>
        <dt>{{ $t('business.permission') }}</dt>
        <dd>{{ permissionName(selected.permission) }}</dd>
        <template v-for="(value, key) in selected.context" :key="key">
            <dt>{{ labels[key] ?? key }}</dt>
            <dd>{{ value }}</dd>
        </template>
    </dl>
</template>
<style scoped>
.audit-diff {
    width: 100%;
    text-align: left;
    table-layout: fixed;
}

.audit-diff :is(th, td) {
    padding: 8px;
    overflow-wrap: anywhere;
    border: 1px solid hsl(var(--border));
}

.audit-diff td:first-of-type {
    background: rgb(239 68 68 / 10%);
}

.audit-diff td:last-child {
    background: rgb(16 185 129 / 12%);
}

.audit-history li {
    padding-left: 12px;
    margin: 10px 0;
    border-left: 2px solid hsl(var(--primary));
}

dt {
    margin: 16px 0 4px;
    line-height: 1.65;
    color: hsl(var(--muted-foreground));
}

dd {
    overflow-wrap: anywhere;
}
</style>
