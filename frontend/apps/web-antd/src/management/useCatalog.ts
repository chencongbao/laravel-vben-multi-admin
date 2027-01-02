import type { Ref } from 'vue';

import type { Item, List, Resource, Verb } from './types';

import { computed } from 'vue';

import { $t, $te, i18n } from '@vben/locales';
export function useCatalog(
    props: { resource: Resource },
    list: Ref<List | undefined>,
    applied: Ref<string>,
    selected: Ref<string[]>,
    op: Ref<undefined | Verb>,
) {
    function translated(key: string) {
        const [group, id] = key.split('.');
        return group && id
            ? list.value?.labels?.[i18n.global.locale.value]?.[group]?.[id]
            : undefined;
    }
    function displayLabel(resource: string, label: string) {
        if (resource === 'menus' || resource === 'permissions')
            return translated(label) ?? ($te(label) ? $t(label) : label);
        if (['roles', 'users'].includes(resource) && label === '超级管理员')
            return $t('business.superAdministrator');
        if (
            ['roles', 'users'].includes(resource) &&
            ['管理员', '管理账号'].includes(label)
        )
            return $t('business.admin');
        if (resource === 'roles' && label === '系统管理员')
            return $t('business.systemAdmin');
        return label;
    }
    const catalog = computed(() =>
        ['menus', 'permissions'].includes(props.resource),
    );
    function sectionName(key: string) {
        if (key === 'workspace') return $t('business.baseGroup');
        const logs = 'menu.panel_audit_' + key.replaceAll('-', '_');
        if ($te(logs)) return $t(logs);
        if (['brand', 'security', 'smtp'].includes(key))
            return $t('business.' + key + 'Settings');
        if ($te('menu.' + key)) return $t('menu.' + key);
        if ($te('business.' + key)) return $t('business.' + key);
        return key;
    }
    const filtered = computed(() => {
        const items = list.value?.items ?? [];
        if (!catalog.value || !applied.value) return items;
        const keyword = applied.value.toLocaleLowerCase();
        return items.filter((row) =>
            [
                row.id,
                row.record_id,
                row.label,
                displayLabel(props.resource, row.label),
                row.permission,
            ].some((v) =>
                String(v ?? '')
                    .toLocaleLowerCase()
                    .includes(keyword),
            ),
        );
    });
    const groups = computed(() => {
        const map = new Map<string, Item[]>();
        for (const row of filtered.value) {
            const key = row.group ?? 'workspace';
            if (!map.has(key)) map.set(key, []);
            map.get(key)!.push(row);
        }
        return Array.from(map, ([key, rows]) => ({
            key: 'group:' + key,
            title: sectionName(key),
            children: rows.map((row) => ({
                key: 'item:' + row.id,
                title: displayLabel(props.resource, row.label),
            })),
        }));
    });
    const rows = computed(() => {
        const id = selected.value[0];
        const data = filtered.value;
        if (!id || !catalog.value) return data;
        return data.filter(
            (row) => id === 'group:' + row.group || id === 'item:' + row.id,
        );
    });
    const bindingTree = computed(() => {
        const options =
            op.value === 'menus'
                ? list.value?.menuChoices
                : list.value?.choices;
        const map = new Map<
            string,
            { title: string; value: number | string }[]
        >();
        for (const choice of options ?? []) {
            const key = choice.group ?? 'workspace';
            if (!map.has(key)) map.set(key, []);
            map.get(key)!.push({
                value: choice.value,
                title: displayLabel(
                    op.value === 'menus' ? 'menus' : 'permissions',
                    choice.label,
                ),
            });
        }
        return Array.from(map, ([key, children]) => ({
            title: sectionName(key),
            value: 'group:' + key,
            children,
        }));
    });
    return {
        catalog,
        translated,
        displayLabel,
        filtered,
        groups,
        rows,
        bindingTree,
    };
}
