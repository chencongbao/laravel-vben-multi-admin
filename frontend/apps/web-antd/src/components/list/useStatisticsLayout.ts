import type { Ref } from 'vue';

import type { Choice, Layout } from './columns';

import { computed, ref } from 'vue';

import { api } from '../../session';
export function useStatisticsLayout(
    props: { detail: boolean; pageKey: string },
    data: Ref<undefined | { metrics: Record<string, null | number> }>,
) {
    const settingsError = ref('');
    const open = ref(false);
    const saving = ref(false);
    const ready = ref(false);
    const draft = ref<Choice[]>([]);
    const drag = ref(-1);
    const layout = ref<Layout>({ revision: 0, columns: [] });
    const pref = (props.detail ? 'stats:' : 'summary:') + props.pageKey;

    const defaults = (key: string) =>
        props.detail ||
        [
            'assigned',
            'denied',
            'disabled',
            'enabled',
            'errors',
            'managed',
            'rate',
            'recent',
            'success',
            'total',
            'verified',
        ].includes(key);
    async function preferences() {
        settingsError.value = '';
        try {
            layout.value = await api<Layout>(
                'preferences/columns?page_key=' + encodeURIComponent(pref),
            );
            ready.value = true;
        } catch (error_) {
            settingsError.value = (error_ as Error).message;
        }
    }
    void preferences();
    const keys = computed(() => Object.keys(data.value?.metrics ?? {}));
    const ordered = computed(() => {
        const old = layout.value.columns.filter((x) =>
            keys.value.includes(x.field),
        );
        return [
            ...old,
            ...keys.value
                .filter((k) => !old.some((x) => x.field === k))
                .map((field) => ({ field, visible: defaults(field) })),
        ];
    });
    const shown = (key: string, def = true) =>
        layout.value.columns.find((x) => x.field === key)?.visible ?? def;
    const cols = ['auto', 'two', 'three', 'four'];
    const columns = computed(() => cols.find((c) => shown(c, false)) ?? 'auto');
    const charts = ref<string[]>([]);
    const count = ref('auto');
    const density = ref(false);
    const options = ['distribution', 'trend', 'breakdown'];
    function reset() {
        draft.value = keys.value.map((field) => ({
            field,
            visible: defaults(field),
        }));
        density.value = false;
        count.value = 'auto';
        charts.value = [...options];
    }
    async function edit() {
        if (!ready.value) await preferences();
        if (!ready.value) return;
        draft.value = ordered.value.map((x) => ({ ...x }));
        density.value = shown('compact', false);
        count.value = columns.value;
        charts.value = options.filter((k) => shown(k));
        open.value = true;
    }
    function move(i: number, j: number) {
        if (i < 0 || j < 0 || j >= draft.value.length) return;
        draft.value.splice(j, 0, ...draft.value.splice(i, 1));
    }
    async function save() {
        if (saving.value || !draft.value.some((x) => x.visible)) return;
        saving.value = true;
        settingsError.value = '';
        try {
            const choices = [
                ...draft.value,
                { field: 'compact', visible: density.value },
                ...cols.slice(1).map((field) => ({
                    field,
                    visible: field === count.value,
                })),
                ...options.map((field) => ({
                    field,
                    visible: charts.value.includes(field),
                })),
            ];
            layout.value = await api<Layout>('preferences/columns/save', {
                page_key: pref,
                columns: props.detail ? choices : draft.value,
                revision: layout.value.revision,
            });
            open.value = false;
        } catch (error_) {
            settingsError.value = (error_ as Error).message;
            ready.value = false;
        } finally {
            saving.value = false;
        }
    }
    return {
        shown,
        columns,
        ordered,
        charts,
        cols,
        count,
        density,
        draft,
        drag,
        edit,
        move,
        open,
        options,
        reset,
        save,
        saving,
        settingsError,
    };
}
