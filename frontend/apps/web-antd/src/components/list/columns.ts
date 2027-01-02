import { type InjectionKey, provide, ref, type Ref } from 'vue';
export type GridColumn = {
    dataIndex?: string;
    fixed?: 'right';
    key?: string;
    title: string;
    width?: number;
};
export type Choice = { field: string; visible: boolean; width?: number };
export type Layout = { columns: Choice[]; revision: number };
export const columnHost: InjectionKey<{
    paused: Ref<boolean>;
    target: Ref<HTMLElement | undefined>;
}> = Symbol('listColumns');
export function useColumnHost() {
    const paused = ref(false);
    const target = ref<HTMLElement>();
    provide(columnHost, { target, paused });
    return {
        target: (el: unknown) => {
            target.value = el instanceof HTMLElement ? el : undefined;
        },
        paused,
    };
}
export const fieldOf = (c: GridColumn) => c.key ?? c.dataIndex ?? '';
export function mergeLayout(columns: GridColumn[], saved: Choice[]) {
    const available = new Set(
        columns
            .map((value) => fieldOf(value))
            .filter((k) => k && k !== 'actions'),
    );
    const result: Choice[] = [];
    for (const item of saved)
        if (available.delete(item.field)) result.push({ ...item });
    if (available.delete('id')) result.unshift({ field: 'id', visible: true });
    for (const field of available) result.push({ field, visible: true });
    if (result.length > 0 && !result.some((i) => i.visible))
        result[0]!.visible = true;
    return result;
}
