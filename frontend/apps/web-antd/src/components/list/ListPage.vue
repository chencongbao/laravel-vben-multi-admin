<script setup lang="ts">
import type { Source } from './statistics';

import { ref, useId } from 'vue';

import { Download, RotateCw, Search } from '@vben/icons';
import { $t } from '@vben/locales';

import { Alert, Button, Pagination } from 'ant-design-vue';

import AutoRefresh from './AutoRefresh.vue';
import { useColumnHost } from './columns';
import ListStatistics from './ListStatistics.vue';
import { type ControlSize, defaultControlSize } from './sizes';
import StatisticsModal from './StatisticsModal.vue';
import { useListPreferences } from './useListPreferences';
const props = defineProps<{
    busy: boolean;
    canExport?: boolean;
    download?: () => Promise<void>;
    failed?: boolean;
    fixedSize?: boolean;
    page: number;
    pageKey: string;
    pageSize: number;
    paused?: boolean;
    reload: () => Promise<void>;
    size?: ControlSize;
    statistics?: Source;
    title: string;
    total: number;
}>();
defineEmits<{ change: [page: number, size: number]; reset: []; search: [] }>();
const { target: columnSlot, paused: editingColumns } = useColumnHost();
const filterId = useId();
const error = ref('');
const exporting = ref(false);
const {
    advanced,
    filters,
    setVisibility,
    toggleAdvanced,
    detailOpen,
    statEditing,
    statMode,
    hasStats,
    hasDetails,
    statKey,
    setStats,
} = useListPreferences(props);
async function save() {
    if (exporting.value || props.busy || !props.download) return;
    error.value = '';
    exporting.value = true;
    try {
        await props.download();
    } catch (error_) {
        error.value =
            error_ instanceof Error
                ? error_.message
                : $t('business.actionFailed');
    } finally {
        exporting.value = false;
    }
}
</script>
<template>
    <div class="list-page" :data-list-size="size ?? defaultControlSize">
        <header>
            <h2>{{ title }}</h2>
        </header>
        <div class="toolbar list-controls">
            <div>
                <Button :disabled="busy || exporting" @click="reload()">
                    <RotateCw />
                    {{ $t('business.refresh') }}
                </Button>
                <div
                    v-if="$slots.filters"
                    class="filter-toggle"
                    :class="{ paired: !!$slots.advanced }"
                >
                    <Button
                        :aria-controls="filterId"
                        :aria-expanded="filters"
                        @click="setVisibility(!filters)"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            aria-hidden="true"
                        >
                            <path d="M3 5h18l-7 8v6l-4 1v-7z" />
                        </svg>
                        {{ $t('business.listFilter') }}
                    </Button>
                    <Button
                        v-if="$slots.advanced"
                        type="primary"
                        class="filter-arrow"
                        :aria-controls="filterId"
                        :aria-expanded="filters && advanced"
                        :aria-label="
                            $t(
                                filters && advanced
                                    ? 'business.collapseFilters'
                                    : 'business.expandFilters',
                            )
                        "
                        :title="
                            $t(
                                filters && advanced
                                    ? 'business.collapseFilters'
                                    : 'business.expandFilters',
                            )
                        "
                        @click="toggleAdvanced"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="M12 4v16m-7-7 7 7 7-7" />
                        </svg>
                    </Button>
                </div>
                <div
                    v-if="hasStats"
                    class="filter-toggle"
                    :class="{ paired: hasDetails }"
                >
                    <Button
                        :aria-expanded="!!statMode"
                        @click="setStats(statMode ? 0 : 1)"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            fill="none"
                            stroke-width="2"
                        >
                            <path
                                d="M4 20V10h3v10zM11 20V4h3v16zM18 20V8h3v12z"
                            />
                        </svg>
                        {{ $t('business.stats_title') }}
                    </Button>
                    <Button
                        v-if="hasDetails"
                        class="filter-arrow"
                        type="primary"
                        :title="$t('business.stats_detail')"
                        aria-haspopup="dialog"
                        :aria-label="$t('business.stats_detail')"
                        @click="detailOpen = true"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            fill="none"
                            stroke-width="2"
                        >
                            <path d="M14 4h6v6M20 4l-9 9M10 5H4v15h15v-6" />
                        </svg>
                    </Button>
                </div>
                <slot name="actions"></slot>
            </div>
            <div>
                <AutoRefresh
                    :paused="
                        !!paused ||
                        busy ||
                        exporting ||
                        editingColumns ||
                        statEditing ||
                        detailOpen
                    "
                    :failed="!!failed"
                    :refresh="reload"
                />
                <Button
                    v-if="canExport && download"
                    :disabled="busy || !total"
                    :loading="exporting"
                    @click="save"
                >
                    <Download />
                    {{ $t('business.exportPage') }}
                </Button>
                <span :ref="columnSlot" style="display: contents"></span>
                <slot name="tools"></slot>
            </div>
        </div>
        <form
            class="list-controls"
            v-if="$slots.filters"
            :id="filterId"
            v-show="filters"
            @submit.prevent="!busy && !exporting && $emit('search')"
        >
            <div class="filter-grid">
                <slot name="filters"></slot>
                <slot v-if="advanced" name="advanced"></slot>
                <div class="commands">
                    <Button
                        type="primary"
                        html-type="submit"
                        :disabled="busy || exporting"
                    >
                        <Search />
                        {{ $t('business.searchText') }}
                    </Button>
                    <Button
                        :disabled="busy || exporting"
                        @click="$emit('reset')"
                    >
                        <RotateCw style="transform: scaleX(-1)" />
                        {{ $t('business.reset') }}
                    </Button>
                </div>
            </div>
        </form>
        <Alert
            v-if="error"
            show-icon
            closable
            type="error"
            :message="error"
            @close="error = ''"
        />
        <slot name="notice"></slot>
        <slot name="statistics"></slot>
        <ListStatistics
            v-if="statistics && hasStats && statMode"
            :key="statKey"
            :source="statistics"
            :page-key="pageKey"
            :detail="false"
            @editing="statEditing = $event"
        />
        <StatisticsModal
            v-if="statistics && hasStats && hasDetails && detailOpen"
            :source="statistics"
            :page-key="pageKey"
            :title="title"
            @close="detailOpen = false"
        />
        <div class="content" :class="{ split: !!$slots.sidebar }">
            <div v-if="$slots.sidebar" class="side">
                <slot name="sidebar"></slot>
            </div>
            <div class="grid-card">
                <slot></slot>
                <footer>
                    <span>
                        {{ $t('business.total') }} {{ total }}
                        {{ $t('business.records') }}
                    </span>
                    <Pagination
                        :current="page"
                        :total="total"
                        :page-size="pageSize"
                        :disabled="busy || exporting"
                        :show-size-changer="!fixedSize"
                        :page-size-options="['10', '20', '50']"
                        @change="
                            (p: number, s: number) =>
                                $emit('change', s !== pageSize ? 1 : p, s)
                        "
                    />
                </footer>
            </div>
        </div>
    </div>
</template>
<style scoped>
.filter-toggle {
    display: inline-flex;
    flex: none;
}

.filter-toggle.paired button:first-child {
    border-inline-end: 0;
    border-start-end-radius: 0;
    border-end-end-radius: 0;
}

.toolbar .filter-toggle button.filter-arrow {
    width: calc(var(--list-height) - 6px);
    padding: 0;
    border-start-start-radius: 0;
    border-end-start-radius: 0;
}

.filter-arrow svg {
    transition: transform 0.16s ease;
}

.filter-arrow[aria-expanded='true'] svg {
    transform: rotate(180deg);
}

@media (prefers-reduced-motion: reduce) {
    .filter-arrow svg {
        transition: none;
    }
}

.list-page {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
    font-size: 14px;
    color: hsl(var(--foreground));
}

header,
.toolbar,
.toolbar > div,
.commands,
footer {
    display: flex;
    flex-wrap: wrap;
    gap: var(--list-gap);
    align-items: center;
}

.toolbar > div {
    column-gap: 8px;
}

header,
.toolbar {
    justify-content: space-between;
}

header,
form,
.side,
.grid-card {
    background: hsl(var(--card));
    border: 1px solid hsl(var(--border));
    border-radius: 4px;
}

header {
    padding: 15px 18px;
}

h2 {
    font-size: 18px;
    font-weight: 600;
    line-height: 1.45;
}

form {
    min-width: 0;
    padding: 15px 16px;
    container: list-filters / inline-size;
}

.filter-grid {
    display: grid;
    grid-template-columns: repeat(var(--filter-columns, 1), minmax(0, 1fr));
    gap: 12px;
    align-items: center;
}

/* Use the available form width after sidebar, padding and borders. */
@container list-filters (min-width: 508px) {
    .filter-grid {
        --filter-columns: 2;
    }
}

@container list-filters (min-width: 1028px) {
    .filter-grid {
        --filter-columns: 4;
    }
}

@container list-filters (min-width: 1548px) {
    .filter-grid {
        --filter-columns: 6;
    }
}

@container list-filters (min-width: 2068px) {
    .filter-grid {
        --filter-columns: 8;
    }
}

.toolbar :deep(.ant-btn-default),
.commands :deep(.ant-btn-default) {
    color: hsl(var(--primary));
    background: hsl(var(--card));
    border-color: color-mix(
        in srgb,
        hsl(var(--primary)) 55%,
        hsl(var(--border))
    );
}

.toolbar :deep(.ant-btn-default:hover),
.commands :deep(.ant-btn-default:hover) {
    background: hsl(var(--primary) / 8%);
}

.content {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
    min-width: 0;
}

.content.split {
    grid-template-columns: minmax(210px, 21%) minmax(0, 1fr);
    align-items: start;
}

.side {
    max-height: 68vh;
    padding: 10px;
    overflow: auto;
}

.grid-card {
    min-width: 0;
    overflow: hidden;
}

footer {
    gap: 16px;
    justify-content: center;
    padding: 13px 10px;
    font-size: 13px;
    color: hsl(var(--muted-foreground));
    border-top: 1px solid hsl(var(--border));
}

/* The card frames the table and footer. Keep only the grid cell dividers. */
.grid-card :deep(.vxe-table--border-line) {
    display: none;
}

.grid-card :deep(.vxe-table) {
    font-size: 13px;
}

.grid-card :deep(.vxe-table--header-wrapper) {
    background-color: hsl(var(--muted) / 55%);
}

@media (width < 768px) {
    .toolbar {
        min-width: 0;
        padding-block: 2px;
        overflow-x: auto;
        overscroll-behavior-x: contain;
        scrollbar-width: thin;
    }

    .toolbar,
    .toolbar > div {
        flex-wrap: nowrap;
        white-space: nowrap;
    }

    .toolbar > div {
        flex: none;
    }
}

@media (max-width: 920px) {
    .content.split {
        grid-template-columns: minmax(0, 1fr);
    }

    .side {
        max-height: 200px;
    }
}

.grid-card :deep(.vxe-grid) {
    padding: 0 !important;
}

.grid-card :deep(.vxe-table--render-default) {
    --vxe-ui-table-border-color: hsl(var(--border));
}

html.dark .list-page {
    --list-ink: color-mix(in srgb, hsl(var(--primary)) 55%, white);
}

.list-page :deep(.text-primary),
.list-page :deep(.ant-btn-link),
.list-page :deep(.ant-btn-default:not(:disabled)),
.list-page :deep(.switcher) {
    color: var(--list-ink, hsl(var(--primary)));
}
</style>
