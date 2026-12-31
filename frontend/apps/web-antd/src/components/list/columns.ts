import { provide, ref, type InjectionKey, type Ref } from "vue";
export type GridColumn = {
    title: string;
    key?: string;
    dataIndex?: string;
    width?: number;
    fixed?: "right";
};
export type Choice = { field: string; visible: boolean; width?: number };
export type Layout = { revision: number; columns: Choice[] };
export const columnHost: InjectionKey<{
    target: Ref<HTMLElement | undefined>;
    paused: Ref<boolean>;
}> = Symbol("listColumns");
export function useColumnHost() {
    const target = ref<HTMLElement>(),
        paused = ref(false);
    provide(columnHost, { target, paused });
    return {
        target: (el: unknown) => {
            target.value = el instanceof HTMLElement ? el : undefined;
        },
        paused,
    };
}
export const fieldOf = (c: GridColumn) => c.key ?? c.dataIndex ?? "";
export function mergeLayout(columns: GridColumn[], saved: Choice[]) {
    const available = new Set(columns.map(fieldOf).filter((k) => k && k !== "actions"));
    const result: Choice[] = [];
    for (const item of saved) if (available.delete(item.field)) result.push({ ...item });
    if (available.delete("id")) result.unshift({ field: "id", visible: true });
    for (const field of available) result.push({ field, visible: true });
    if (result.length && !result.some((i) => i.visible)) result[0]!.visible = true;
    return result;
}
