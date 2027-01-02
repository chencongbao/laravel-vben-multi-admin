<script setup lang="ts">
import type { Source } from './statistics';

import {
    computed,
    defineAsyncComponent,
    onBeforeUnmount,
    ref,
    watch,
} from 'vue';

import { Settings } from '@vben/icons';
import { $t, i18n } from '@vben/locales';

import { Alert, Button, Spin } from 'ant-design-vue';

import { api } from '../../session';
import StatisticsSettings from './StatisticsSettings.vue';
import { useListRead } from './useListRead';
import { useStatisticsLayout } from './useStatisticsLayout';
const props = defineProps<{
    detail: boolean;
    pageKey: string;
    source: Source;
}>();
const emit = defineEmits<{ editing: [boolean] }>();
const Chart = defineAsyncComponent(() => import('./StatisticsChart.vue'));
const t = (key: string) => $t('business.stats_' + key);
type Data = {
    groups: Record<string, { amount: number; label: number | string }[]>;
    metrics: Record<string, null | number>;
};
const data = ref<Data>();
const loading = ref(false);
const error = ref('');
const tab = ref('overview');
const layout = useStatisticsLayout(props, data);
const { shown, columns, ordered, edit, open, settingsError } = layout;
const { begin } = useListRead(api);
onBeforeUnmount(() => {
    emit('editing', false);
});
watch(open, (v) => emit('editing', v));
async function load() {
    const request = begin();
    loading.value = true;
    error.value = '';
    data.value = undefined;
    try {
        const out = await request.get<Data>(
            props.source.url +
                (props.source.url.includes('?') ? '&' : '?') +
                'statistics=' +
                (props.detail ? 'detail' : 'basic'),
        );
        if (request.current()) data.value = out;
    } catch (error_) {
        if (request.current()) error.value = (error_ as Error).message;
    } finally {
        if (request.current()) loading.value = false;
    }
}
watch([() => props.source, () => props.detail], load, { immediate: true });
const palette: Record<string, string> = {
    enabled: '#059669',
    success: '#059669',
    disabled: '#e45761',
    errors: '#e45761',
    denied: '#d97706',
    pending: '#9772db',
    rate: '#7259db',
    restricted: '#d97706',
    managed: '#7259db',
    actors: '#0891b2',
    verified: '#7259db',
    recent: '#0891b2',
    assigned: '#0891b2',
};
function format(k: string) {
    const n = data.value?.metrics[k];
    const unit = ['average', 'maximum'].includes(k) ? ' ms' : '';
    if (n == null) return '—';
    return (
        new Intl.NumberFormat(i18n.global.locale.value, {
            maximumFractionDigits: 2,
        }).format(n) + (k === 'rate' ? '%' : unit)
    );
}
const section = (type: string) => {
    if (type === 'line') return 'trend';
    return type === 'bar' ? 'breakdown' : 'distribution';
};
const groups = computed(() => {
    const m = data.value?.metrics ?? {};
    const dist = [
        'enabled',
        'disabled',
        'success',
        'denied',
        'pending',
        'errors',
    ]
        .filter((k) => k in m)
        .map((k) => ({
            name: t(k),
            value: Number(m[k]),
            itemStyle: { color: palette[k] },
        }));
    const out = shown('distribution')
        ? [{ key: 'distribution', type: 'pie', points: dist }]
        : [];
    for (const [key, rows] of Object.entries(data.value?.groups ?? {})) {
        const daily = ['created', 'daily'].includes(key);
        if (shown(daily ? 'trend' : 'breakdown'))
            out.push({
                key,
                type: daily ? 'line' : 'bar',
                points: rows.map((r) => ({
                    name: String(r.label),
                    value: Number(r.amount),
                    itemStyle: { color: '#4179ec' },
                })),
            });
    }
    return out;
});
watch(groups, (gs) => {
    if (!loading.value && !gs.some((g) => section(g.type) === tab.value))
        tab.value = 'overview';
});
</script>
<template>
    <section class="stats" :class="{ summary: !detail }">
        <div v-if="detail" class="heading">
            <div class="tabs">
                <Button
                    v-for="name in [
                        'overview',
                        ...groups.map((g) => section(g.type)),
                    ]"
                    :key="name"
                    :type="tab === name ? 'primary' : 'text'"
                    @click="tab = name"
                >
                    {{ t(name === 'overview' ? 'all' : name) }}
                </Button>
            </div>
            <div class="tools">
                <Button :loading="loading" @click="load">
                    {{ $t('business.refresh') }}
                </Button>
                <Button :disabled="!data" @click="edit">
                    <Settings :size="15" />
                    {{ t('settings') }}
                </Button>
            </div>
        </div>
        <Button
            v-else
            class="summary-settings"
            :disabled="!data"
            :aria-label="t('summarySettings')"
            :title="t('summarySettings')"
            @click="edit"
        >
            <Settings :size="16" />
        </Button>
        <Alert
            v-if="error || (!open && settingsError)"
            type="error"
            :message="error || settingsError"
        />
        <Spin v-if="loading" />
        <div
            v-if="data && tab === 'overview'"
            class="cards"
            :class="[columns, { compact: shown('compact', false) }]"
        >
            <article
                v-for="{ field: k } in ordered.filter((x) => x.visible)"
                :key="k"
                :style="{ '--accent': palette[k] || 'hsl(var(--primary))' }"
            >
                <span class="mark" aria-hidden="true">
                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                    >
                        <path
                            :d="
                                ['success', 'enabled', 'verified'].includes(k)
                                    ? 'M4 12l5 5L20 6'
                                    : ['disabled', 'errors', 'denied'].includes(
                                            k,
                                        )
                                      ? 'M6 6l12 12M6 18L18 6'
                                      : k === 'rate'
                                        ? 'M5 19L19 5M6 5v2M18 17v2'
                                        : [
                                                'average',
                                                'maximum',
                                                'recent',
                                            ].includes(k)
                                          ? 'M12 3a9 9 0 1 1 0 18 9 9 0 1 1 0-18M12 7v5l4 2'
                                          : 'M5 18v-5m7 5V5m7 13V9'
                            "
                        />
                    </svg>
                </span>
                <div>
                    <span>{{ t(k) }}</span>
                    <b>{{ format(k) }}</b>
                </div>
            </article>
        </div>
        <div class="graphs" v-if="detail && data && groups.length > 0">
            <section
                v-for="g in groups.filter(
                    (g) => tab === 'overview' || section(g.type) === tab,
                )"
                :key="g.key"
            >
                <strong>{{ t(g.key) }}</strong>
                <Chart
                    v-if="g.points.some((p) => p.value)"
                    :type="g.type"
                    :points="g.points"
                />
                <p v-else>{{ t('empty') }}</p>
            </section>
        </div>
        <StatisticsSettings
            :layout="layout"
            :detail="detail"
            :source="source"
        />
    </section>
</template>
<style scoped>
.stats {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
    min-width: 0;
    container-type: inline-size;
}

.heading,
.heading :deep(button),
article {
    display: flex;
    gap: 8px;
    align-items: center;
}

.heading,
article {
    justify-content: space-between;
}

.cards,
.graphs {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}

.cards.two {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.cards.four,
.cards.auto:where(:has(article:nth-child(8))) {
    grid-template-columns: repeat(4, minmax(0, 1fr));
}

.graphs {
    grid-template-columns: repeat(auto-fit, minmax(min(320px, 100%), 1fr));
}

article,
.graphs section {
    min-width: 0;
    padding: 14px 18px;
    background: hsl(var(--card));
    border: 1px solid hsl(var(--border));
    border-radius: 8px;
}

article {
    min-height: 88px;
    text-align: right;
}

.mark {
    flex: none;
    padding: 11px;
    color: var(--accent);
    background: color-mix(in srgb, var(--accent) 12%, transparent);
    border-radius: 50%;
}

.mark svg {
    width: 22px;
    height: 22px;
}

article div span,
p {
    font-size: 13px;
    color: hsl(var(--muted-foreground));
}

b {
    display: block;
    font-size: 23px;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

.compact article {
    min-height: 0;
    padding: 8px 14px;
}

.compact b {
    font-size: 18px;
}

.compact .mark {
    display: none;
}

.compact article div {
    display: flex;
    gap: 6px;
    align-items: center;
    justify-content: space-between;
    width: 100%;
}

p {
    padding: 50px;
    text-align: center;
}

@container (max-width:780px) {
    .stats .cards[class] {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 8px;
    }

    article {
        padding: 10px;
    }

    .mark {
        padding: 5px;
    }

    .mark svg {
        width: 16px;
        height: 16px;
    }

    b {
        font-size: 19px;
    }
}

@container (max-width:430px) {
    .stats .cards article {
        display: block;
        text-align: left;
    }

    .mark {
        display: none;
    }

    .compact article div {
        display: block;
    }
}

.tabs,
.tools {
    display: flex;
    gap: 6px;
    align-items: center;
}

.tabs {
    min-width: 0;
    max-width: 100%;
    overflow: auto;
}

.heading {
    flex-wrap: wrap;
}

.stats.summary {
    display: flex;
    gap: 8px;
    align-items: center;
    min-width: 0;
    max-width: 100%;
}

.summary .cards {
    display: flex;
    flex: 1;
    gap: 8px;
    min-width: 0;
    overflow-x: auto;
    scrollbar-width: thin;
}

.summary .cards article {
    display: flex;
    flex: 1 0 135px;
    gap: 12px;
    justify-content: flex-start;
    min-width: max-content;
    min-height: 72px;
    padding: 8px 16px;
    text-align: left;
}

.summary article b {
    font-size: 20px;
    line-height: 26px;
    color: var(--accent);
}

.summary .mark {
    padding: 9px;
}

.summary .mark svg {
    width: 18px;
    height: 18px;
}

.summary-settings {
    display: grid;
    flex: none;
    place-content: center;
    order: 2;
    width: 36px;
    height: 36px;
    margin-left: auto;
}

:global(.dark) .summary b {
    color: color-mix(in srgb, var(--accent), white 30%);
}

@container (max-width:780px) {
    .summary .cards article {
        flex-basis: 118px;
        padding: 8px 12px;
    }

    .summary .mark {
        display: none;
    }
}

@media (max-width: 768px) {
    .tabs {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        width: 100%;
    }

    .tabs button {
        padding-inline: 4px;
    }

    .tools {
        justify-content: flex-end;
        width: 100%;
    }
}
</style>
