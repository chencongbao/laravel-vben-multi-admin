<script setup lang="ts" generic="T extends Record<string, unknown>">
import { $t } from "@vben/locales";
import "./components/list/sizes.css";
import { watch, computed, ref, onMounted, onBeforeUnmount } from "vue";
import { useVbenVxeGrid } from "@vben/plugins/vxe-table";
import ColumnSettings from "./components/list/ColumnSettings.vue";
import {
    mergeLayout,
    fieldOf,
    type GridColumn as Column,
    type Choice,
} from "./components/list/columns";
const editor = ref<InstanceType<typeof ColumnSettings>>();
const saved = ref<Choice[]>([]);
defineSlots<{ bodyCell(props: { record: T; column: { key: string } }): unknown }>();
const props = defineProps<{
    columns: Column[];
    dataSource: T[];
    loading: boolean;
    rowKey: string;
    pageKey?: string;
}>();
const gridColumns = computed<Column[]>(() => {
    const key = props.pageKey;
    if (!key || props.columns.some((c) => fieldOf(c) === "id")) return props.columns;
    const catalog = /^(menus|permissions)(\.|$)/.test(key);
    const columns = catalog ? props.columns.filter((c) => fieldOf(c) !== "code") : props.columns;
    const width = key.endsWith("devices") ? 325 : catalog ? 285 : 105;
    return [{ title: $t("business.recordId"), dataIndex: "id", width }, ...columns];
});
const viewport = ref(window.innerHeight);
const resize = () => (viewport.value = window.innerHeight);
onMounted(() => window.addEventListener("resize", resize));
onBeforeUnmount(() => window.removeEventListener("resize", resize));
const height = computed(() =>
    Math.min(Math.max(202, props.dataSource.length * 46 + 60), Math.max(320, viewport.value - 410)),
);
const makeColumns = () => {
    const defs = new Map(gridColumns.value.map((c) => [fieldOf(c), c]));
    const cols = mergeLayout(gridColumns.value, saved.value)
        .filter((item) => item.visible)
        .map((item) => {
            const source = defs.get(item.field)!;
            return { ...source, width: item.width ?? source.width };
        });
    const actions = defs.get("actions");
    if (actions) cols.push({ ...actions, width: actions.width });
    return cols.map((c) => ({
        field: fieldOf(c),
        title: c.title,
        width: c.width,
        fixed: c.fixed,
        ...(fieldOf(c) === "actions"
            ? { align: "center" as const, headerAlign: "center" as const }
            : {}),
        resizable: !!props.pageKey && fieldOf(c) !== "actions",
        minWidth: fieldOf(c) === "actions" ? (c.width ?? 130) : c.width ? 80 : 130,
        ...(c.key ? { slots: { default: "cell" } } : {}),
    }));
};
const [Grid, grid] = useVbenVxeGrid<Record<string, unknown>>({
    gridEvents: {
        resizableChange({
            resizeColumn,
            resizeWidth,
        }: {
            resizeColumn: { field: string };
            resizeWidth: number;
        }) {
            editor.value?.resize(resizeColumn.field, resizeWidth);
        },
    },
    gridOptions: {
        columnConfig: { resizable: !!props.pageKey },
        border: true,
        round: false,
        showOverflow: true,
        autoResize: true,
        height: "auto",

        cellConfig: { height: 46 },
        headerCellConfig: { height: 41 },
        minHeight: 180,
        rowConfig: { keyField: props.rowKey, isHover: true },
        pagerConfig: { enabled: false },
        toolbarConfig: { enabled: false },
        columns: makeColumns(),
        data: props.dataSource,
    },
});
watch(
    () => [gridColumns.value, saved.value],
    () => grid.setGridOptions({ columns: makeColumns() }),
);
watch(
    () => [props.dataSource, props.loading],
    () => grid.setGridOptions({ data: props.dataSource, loading: props.loading }),
    { immediate: true },
);
</script>
<template>
    <div class="list-grid" data-list-size="small" :style="{ height: height + 'px' }">
        <ColumnSettings
            v-if="pageKey"
            ref="editor"
            :page-key="pageKey"
            :columns="gridColumns"
            @change="saved = $event"
        />
        <Grid
            ><template #cell="{ row, column }"
                ><slot
                    name="bodyCell"
                    :record="row as T"
                    :column="{ key: column.field }" /></template
        ></Grid>
    </div>
</template>
