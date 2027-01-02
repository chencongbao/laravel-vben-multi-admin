<script setup lang="ts" generic="T extends Record<string, unknown>">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { $t } from '@vben/locales';
import { useVbenVxeGrid } from '@vben/plugins/vxe-table';

import { Checkbox } from 'ant-design-vue';

import {
    type Choice,
    type GridColumn as Column,
    fieldOf,
    mergeLayout,
} from './components/list/columns';
import ColumnSettings from './components/list/ColumnSettings.vue';

import './components/list/sizes.css';
const props = defineProps<{
    columns: Column[];
    dataSource: T[];
    loading: boolean;
    pageKey?: string;
    rowKey: string;
    rowSelectable?: (row: T) => boolean;
    selectable?: boolean;
}>();
defineSlots<{
    bodyCell(props: { column: { key: string }; record: T }): unknown;
}>();
const editor = ref<InstanceType<typeof ColumnSettings>>();
const saved = ref<Choice[]>([]);
type Key = number | string;
const selected = defineModel<Key[]>('selectedKeys', { default: () => [] });
const keyOf = (row: T) => row[props.rowKey] as Key;
const available = computed(() =>
    props.dataSource
        .filter((r) => !props.rowSelectable || props.rowSelectable(r))
        .map((value) => keyOf(value)),
);
watch(
    [() => props.dataSource, () => props.pageKey, () => props.selectable],
    () => {
        if (selected.value.length > 0) selected.value = [];
    },
);
function toggle(id: Key) {
    if (props.loading || !available.value.includes(id)) return;
    selected.value = selected.value.includes(id)
        ? selected.value.filter((k) => k !== id)
        : [...selected.value, id];
}
const gridColumns = computed<Column[]>(() => {
    const key = props.pageKey;
    if (!key || props.columns.some((c) => fieldOf(c) === 'id'))
        return props.columns;
    const catalog = /^(menus|permissions)(\.|$)/.test(key);
    const columns = catalog
        ? props.columns.filter((c) => fieldOf(c) !== 'code')
        : props.columns;
    return [{ title: $t('business.recordId'), dataIndex: 'id' }, ...columns];
});
const viewport = ref(window.innerHeight);
const resize = () => (viewport.value = window.innerHeight);
onMounted(() => window.addEventListener('resize', resize));
onBeforeUnmount(() => window.removeEventListener('resize', resize));
const height = computed(() =>
    Math.min(
        Math.max(202, props.dataSource.length * 46 + 60),
        Math.max(320, viewport.value - 410),
    ),
);
const makeColumns = () => {
    const defs = new Map(gridColumns.value.map((c) => [fieldOf(c), c]));
    const cols = mergeLayout(gridColumns.value, saved.value)
        .filter((item) => item.visible)
        .map((item) => {
            const source = defs.get(item.field)!;
            return { ...source, width: item.width };
        });
    const actions = defs.get('actions');
    if (actions) cols.push({ ...actions, width: undefined });
    const fields = cols.map((c) => ({
        field: fieldOf(c),
        title: c.title,
        width: c.width,
        fixed: c.fixed,
        ...(fieldOf(c) === 'actions'
            ? { align: 'center' as const, headerAlign: 'center' as const }
            : {}),
        resizable: !!props.pageKey && fieldOf(c) !== 'actions',
        minWidth: c.width ? 80 : 130,
        ...(c.key ? { slots: { default: 'cell' } } : {}),
    }));
    return props.selectable
        ? [
              {
                  field: '_selection',
                  width: 48,
                  minWidth: 48,
                  fixed: 'left' as const,
                  align: 'center' as const,
                  headerAlign: 'center' as const,
                  resizable: false,
                  slots: { header: 'batchHeader', default: 'batchCell' },
              },
              ...fields,
          ]
        : fields;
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
        height: 'auto',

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
    () => [gridColumns.value, saved.value, props.selectable],
    () => grid.setGridOptions({ columns: makeColumns() }),
);
watch(
    () => [props.dataSource, props.loading],
    () =>
        grid.setGridOptions({ data: props.dataSource, loading: props.loading }),
    { immediate: true },
);
</script>
<template>
    <div
        class="list-grid"
        data-list-size="small"
        :style="{ height: `${height}px` }"
    >
        <ColumnSettings
            v-if="pageKey"
            ref="editor"
            :page-key="pageKey"
            :columns="gridColumns"
            @change="saved = $event"
        />
        <Grid>
            <template #batchHeader>
                <Checkbox
                    :aria-label="$t('business.selectPage')"
                    :checked="
                        available.length > 0 &&
                        selected.length === available.length
                    "
                    :disabled="loading || available.length === 0"
                    :indeterminate="
                        selected.length > 0 &&
                        selected.length < available.length
                    "
                    @change="
                        selected =
                            selected.length === available.length
                                ? []
                                : [...available]
                    "
                />
            </template>
            <template #batchCell="{ row }">
                <Checkbox
                    :aria-label="
                        $t('business.selectRow', { id: keyOf(row as T) })
                    "
                    :checked="selected.includes(keyOf(row as T))"
                    :disabled="loading || !available.includes(keyOf(row as T))"
                    @change="toggle(keyOf(row as T))"
                />
            </template>
            <template #cell="{ row, column }">
                <slot
                    name="bodyCell"
                    :record="row as T"
                    :column="{ key: column.field }"
                ></slot>
            </template>
        </Grid>
    </div>
</template>
