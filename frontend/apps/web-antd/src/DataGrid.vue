<script setup lang="ts" generic="T extends Record<string, unknown>">
import { watch } from "vue";
import { useVbenVxeGrid } from "@vben/plugins/vxe-table";
type Column = { title: string; key?: string; dataIndex?: string; width?: number };
defineSlots<{ bodyCell(props: { record: T; column: { key: string } }): unknown }>();
const props = defineProps<{
    columns: Column[];
    dataSource: T[];
    loading: boolean;
    rowKey: string;
}>();
const [Grid, grid] = useVbenVxeGrid<Record<string, unknown>>({
    gridOptions: {
        border: false,
        round: true,
        showOverflow: true,
        autoResize: true,
        height: "auto",
        minHeight: 180,
        rowConfig: { keyField: props.rowKey, isHover: true },
        pagerConfig: { enabled: false },
        toolbarConfig: { enabled: false },
        columns: props.columns.map((c) => ({
            field: c.key || c.dataIndex,
            title: c.title,
            width: c.width,
            minWidth: c.width ?? 130,
            ...(c.key ? { slots: { default: "cell" } } : {}),
        })),
        data: props.dataSource,
    },
});
watch(
    () => [props.dataSource, props.loading],
    () => grid.setGridOptions({ data: props.dataSource, loading: props.loading }),
    { immediate: true },
);
</script>
<template>
    <Grid
        ><template #cell="{ row, column }"
            ><slot name="bodyCell" :record="row as T" :column="{ key: column.field }" /></template
    ></Grid>
</template>
