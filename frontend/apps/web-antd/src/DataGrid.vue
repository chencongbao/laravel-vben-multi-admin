<script setup lang="ts" generic="T extends Record<string, unknown>">
import { watch, computed, ref, onMounted, onBeforeUnmount } from "vue";
import { useVbenVxeGrid } from "@vben/plugins/vxe-table";
type Column = { title: string; key?: string; dataIndex?: string; width?: number; fixed?: "right" };
defineSlots<{ bodyCell(props: { record: T; column: { key: string } }): unknown }>();
const props = defineProps<{
    columns: Column[];
    dataSource: T[];
    loading: boolean;
    rowKey: string;
}>();
const viewport = ref(window.innerHeight);
const resize = () => (viewport.value = window.innerHeight);
onMounted(() => window.addEventListener("resize", resize));
onBeforeUnmount(() => window.removeEventListener("resize", resize));
const height = computed(() =>
    Math.min(Math.max(202, props.dataSource.length * 46 + 60), Math.max(320, viewport.value - 410)),
);
const makeColumns = () =>
    props.columns.map((c) => ({
        field: c.key || c.dataIndex,
        title: c.title,
        width: c.width,
        fixed: c.fixed,
        minWidth: c.width ?? 130,
        ...(c.key ? { slots: { default: "cell" } } : {}),
    }));
const [Grid, grid] = useVbenVxeGrid<Record<string, unknown>>({
    gridOptions: {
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
    () => props.columns,
    () => grid.setGridOptions({ columns: makeColumns() }),
);
watch(
    () => [props.dataSource, props.loading],
    () => grid.setGridOptions({ data: props.dataSource, loading: props.loading }),
    { immediate: true },
);
</script>
<template>
    <div :style="{ height: height + 'px' }">
        <Grid
            ><template #cell="{ row, column }"
                ><slot
                    name="bodyCell"
                    :record="row as T"
                    :column="{ key: column.field }" /></template
        ></Grid>
    </div>
</template>
