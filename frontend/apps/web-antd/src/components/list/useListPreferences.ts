import type { Source } from './statistics';

import { computed, ref, watch } from 'vue';

import { me, permissions } from '../../session';
export function useListPreferences(props: {
    pageKey: string;
    statistics?: Source;
}) {
    const advanced = ref(false);

    const filters = ref(true);
    const preferenceKey = computed(() => {
        const user = me.value;
        return user && props.pageKey
            ? 'vma:filters:hidden:' +
                  JSON.stringify([user.panel, user.account, props.pageKey])
            : undefined;
    });
    watch(
        preferenceKey,
        (key) => {
            advanced.value = false;
            filters.value = true;
            if (!key) return;
            try {
                filters.value = localStorage.getItem(key) !== '1';
                advanced.value =
                    localStorage.getItem(key + ':expanded') === '1';
            } catch {
                /* Storage may be blocked in private browsing. */
            }
        },
        { immediate: true },
    );
    function setVisibility(visible: boolean, expanded = advanced.value) {
        filters.value = visible;
        advanced.value = expanded;
        const key = preferenceKey.value;
        if (!key) return;
        try {
            if (visible) localStorage.removeItem(key);
            else localStorage.setItem(key, '1');
            if (expanded) localStorage.setItem(key + ':expanded', '1');
            else localStorage.removeItem(key + ':expanded');
        } catch {
            /* Keep the in-memory selection even without browser storage. */
        }
    }
    function toggleAdvanced() {
        setVisibility(true, !filters.value || !advanced.value);
    }
    const detailOpen = ref(false);
    const statEditing = ref(false);
    const statMode = ref(0);
    const statAccess = computed(
        () => me.value?.panel + '.manage.' + props.statistics?.kind + '.',
    );
    const hasStats = computed(
        () =>
            !!props.statistics &&
            permissions.value.includes(statAccess.value + 'statistics'),
    );
    const hasDetails = computed(() =>
        permissions.value.includes(statAccess.value + 'analysis'),
    );
    const statKey = computed(() =>
        me.value
            ? 'vma:statistics:' +
              JSON.stringify([me.value.panel, me.value.account, props.pageKey])
            : '',
    );
    watch(
        statKey,
        (k) => {
            detailOpen.value = false;
            statMode.value = 0;
            try {
                const value = k && Number(localStorage.getItem(k));
                statMode.value = value === 1 || value === 2 ? 1 : 0;
            } catch {}
        },
        { immediate: true },
    );
    watch([hasStats, hasDetails], () => {
        if (!hasStats.value || !hasDetails.value) detailOpen.value = false;
    });
    function setStats(mode: number) {
        statMode.value = mode;
        try {
            if (statKey.value)
                localStorage.setItem(statKey.value, String(mode));
        } catch {}
    }
    return {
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
    };
}
