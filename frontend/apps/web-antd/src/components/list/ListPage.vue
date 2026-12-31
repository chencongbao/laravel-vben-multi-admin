<script setup lang="ts">
import { ref } from "vue";
import { Button, Pagination, Alert } from "ant-design-vue";
import { Download, RotateCw, Search } from "@vben/icons";
import { $t } from "@vben/locales";
import AutoRefresh from "./AutoRefresh.vue";
import { defaultControlSize, type ControlSize } from "./sizes";
import { useColumnHost } from "./columns";
const { target: columnSlot, paused: editingColumns } = useColumnHost();
const props = defineProps<{
    size?: ControlSize;
    title: string;
    page: number;
    pageSize: number;
    total: number;
    busy: boolean;
    paused?: boolean;
    failed?: boolean;
    reload: () => Promise<void>;
    download?: () => Promise<void>;
    canExport?: boolean;
    fixedSize?: boolean;
}>();
defineEmits<{ change: [page: number, size: number]; search: []; reset: [] }>();
const filters = ref(true),
    exporting = ref(false),
    error = ref("");
async function save() {
    if (exporting.value || props.busy || !props.download) return;
    error.value = "";
    exporting.value = true;
    try {
        await props.download();
    } catch (e) {
        error.value = e instanceof Error ? e.message : $t("business.actionFailed");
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
                <Button :disabled="busy || exporting" @click="reload()"
                    ><RotateCw />{{ $t("business.refresh") }}</Button
                >
                <Button v-if="$slots.filters" :aria-expanded="filters" @click="filters = !filters"
                    ><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M3 5h18l-7 8v6l-4 1v-7z" /></svg
                    >{{ $t("business.listFilter") }}</Button
                >
                <slot name="actions" />
            </div>
            <div>
                <AutoRefresh
                    :paused="!!paused || busy || exporting || editingColumns"
                    :failed="!!failed"
                    :refresh="reload"
                />
                <Button
                    v-if="canExport && download"
                    :disabled="busy || !total"
                    :loading="exporting"
                    @click="save"
                    ><Download />{{ $t("business.exportPage") }}</Button
                >
                <span :ref="columnSlot" style="display: contents"></span><slot name="tools" />
            </div>
        </div>
        <form
            class="list-controls"
            v-if="$slots.filters"
            v-show="filters"
            @submit.prevent="!busy && !exporting && $emit('search')"
        >
            <slot name="filters" />
            <div class="commands">
                <Button type="primary" html-type="submit" :disabled="busy || exporting"
                    ><Search />{{ $t("business.searchText") }}</Button
                >
                <Button :disabled="busy || exporting" @click="$emit('reset')"
                    ><RotateCw style="transform: scaleX(-1)" />{{ $t("business.reset") }}</Button
                >
            </div>
        </form>
        <Alert v-if="error" show-icon closable type="error" :message="error" @close="error = ''" />
        <slot name="notice" /><slot name="statistics" />
        <div class="content" :class="{ split: !!$slots.sidebar }">
            <div v-if="$slots.sidebar" class="side"><slot name="sidebar" /></div>
            <div class="grid-card">
                <slot />
                <footer>
                    <span>{{ $t("business.total") }} {{ total }} {{ $t("business.records") }}</span>
                    <Pagination
                        :current="page"
                        :total="total"
                        :page-size="pageSize"
                        :disabled="busy || exporting"
                        :show-size-changer="!fixedSize"
                        :page-size-options="['10', '20', '50']"
                        @change="
                            (p: number, s: number) => $emit('change', s !== pageSize ? 1 : p, s)
                        "
                    />
                </footer>
            </div>
        </div>
    </div>
</template>
<style scoped>
.list-page {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
    color: hsl(var(--foreground));
    font-size: 14px;
}
header,
.toolbar,
.toolbar > div,
form,
.commands,
footer {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--list-gap);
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
    padding: 15px 16px;
}
.toolbar :deep(.ant-btn-default),
.commands :deep(.ant-btn-default) {
    background: hsl(var(--card));
    color: hsl(var(--primary));
    border-color: color-mix(in srgb, hsl(var(--primary)) 55%, hsl(var(--border)));
}
.toolbar :deep(.ant-btn-default:hover),
.commands :deep(.ant-btn-default:hover) {
    background: hsl(var(--primary) / 0.08);
}
.content {
    min-width: 0;
    display: grid;
    gap: 12px;
    grid-template-columns: minmax(0, 1fr);
}
.content.split {
    grid-template-columns: minmax(210px, 21%) minmax(0, 1fr);
    align-items: start;
}
.side {
    overflow: auto;
    max-height: 68vh;
    padding: 10px;
}
.grid-card {
    min-width: 0;
    overflow: hidden;
}
footer {
    gap: 16px;
    justify-content: center;
    padding: 13px 10px;
    color: hsl(var(--muted-foreground));
    font-size: 13px;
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
    background-color: hsl(var(--muted) / 0.55);
}
@media (width < 768px) {
    .toolbar {
        min-width: 0;
        overflow-x: auto;
        overscroll-behavior-x: contain;
        scrollbar-width: thin;
        padding-block: 2px;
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
