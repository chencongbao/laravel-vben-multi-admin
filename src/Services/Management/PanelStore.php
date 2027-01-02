<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Illuminate\Support\Facades\DB;
use LogicException;

final class PanelStore
{
    public static function install(array $panels): void
    {
        $preview = config('laravel-vben-multi-admin.preview_catalog');
        if (! $preview) {
            DB::transaction(fn () => self::sync($panels));

            return;
        }
        if (! app()->environment('local') || ! is_file($preview)) {
            throw new LogicException('Local preview database unavailable');
        }
        $previous = DB::getDefaultConnection();
        config(['database.connections.vma_local_catalog' => ['driver' => 'sqlite', 'database' => $preview, 'foreign_key_constraints' => true]]);
        try {
            DB::setDefaultConnection('vma_local_catalog');
            DB::transaction(fn () => self::sync($panels));
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    public static function menus(array $panel): array
    {
        $menus = array_values(array_filter($panel['menus'], static fn (array $menu) => $menu['path'] !== 'workspace'));
        if ($panel['id'] === 'admin' && ($panel['management'] ?? false)) {
            foreach (['users', 'roles', 'permissions', 'menus', 'devices', 'settings'] as $id) {
                $group = $id === 'settings' ? 'system' : 'access';
                $menus[] = ['path' => "_/$group/$id", 'title' => "menu.$id", 'permission' => "manage.$id.read", 'parent' => $group];
            }
        }

        return $menus;
    }

    public static function group(string $code): string
    {
        if (str_starts_with($code, 'manage.protection.')) {
            return 'settings';
        }
        $parts = explode('.', $code);

        return in_array($parts[0], ['manage', 'audit'], true) ? $parts[1] : $parts[0];
    }

    // Caller holds the installation lock or migration transaction. Never grant roles here.
    public static function sync(array $panels): void
    {
        ksort($panels);
        foreach (array_keys($panels) as $id) {
            Catalog::lock(hash('sha256', 'write:'.$id));
        }
        foreach ($panels as $id => $p) {
            $panel = ['panel_id' => $id];
            $old = DB::table('vma_panels')->where($panel)->lockForUpdate()->first();
            if ($old && (int) $old->user_type !== $p['user_type']) {
                throw new LogicException('Panel identity cannot be reassigned');
            }
            DB::table('vma_panels')->updateOrInsert($panel, ['name' => $p['name'], 'user_type' => $p['user_type']]);
            self::retireWorkspace($p);
            foreach ($p['permissions'] as $code => $label) {
                self::definition('permissions', $panel + ['code' => $code], $label, self::group($code), 0);
            }
            foreach (self::menus($p) as $index => $menu) {
                $code = $menu['path'];
                self::definition('menus', $panel + ['code' => $code], $menu['title'], $menu['parent'] ?? 'workspace', $index);
                DB::table('vma_permission_menus')->updateOrInsert($panel + ['menu' => $code], self::binding($id, $code, $menu['permission']));
            }
            $codes = array_column(self::menus($p), 'path');
            DB::table('vma_roles')->where('panel', $id)->whereNotNull('menu_paths')->orderBy('id')->chunkById(100, function ($rows) use ($id, $codes) {
                foreach ($rows as $role) {
                    if ($role->panel === $id) {
                        self::roleMenus($id, $role->id, array_intersect($codes, json_decode($role->menu_paths, true, flags: JSON_THROW_ON_ERROR)));
                    }
                }
            });
        }
    }

    // Only remove the former built-in binding. Never retire an explicit business grant.
    private static function retireWorkspace(array $panel): void
    {
        $id = $panel['id'];
        $key = ['panel_id' => $id, 'menu' => 'workspace'];
        $binding = DB::table('vma_permission_menus')->where($key)->where('permission', 'workspace.read');
        if (! $binding->exists()) {
            return;
        }

        DB::table('vma_role_menus')->where($key)->delete();
        $binding->delete();
        DB::table('vma_menus')->where(['panel_id' => $id, 'code' => 'workspace'])->delete();
        if (isset($panel['permissions']['workspace.read']) || DB::table('vma_permission_menus')->where(['panel_id' => $id, 'permission' => 'workspace.read'])->exists()) {
            return;
        }
        DB::table('vma_role_permissions')->whereIn('role_id', DB::table('vma_roles')->select('id')->where('panel', $id))->where('permission', $id.'.workspace.read')->delete();
        DB::table('vma_permissions')->where(['panel_id' => $id, 'code' => 'workspace.read'])->delete();
    }

    private static function definition(string $kind, array $key, string $label, string $group, int $order): void
    {
        $query = DB::table('vma_'.$kind)->where($key);
        if (! $query->value('customized')) {
            DB::table('vma_'.$kind)->updateOrInsert($key, ['label' => $label, 'position' => $order, 'parent_key' => $group]);
        }
    }

    public static function roleMenus(string $panel, int $role, array $paths): void
    {
        $key = ['panel_id' => $panel, 'role_id' => $role];
        DB::table('vma_role_menus')->where($key)->delete();
        foreach ($paths as $path) {
            DB::table('vma_role_menus')->insert($key + self::binding($panel, $path));
        }
    }

    public static function binding(string $panel, string $menu, ?string $permission = null): array
    {
        $values = ['menu' => $menu];
        if ($permission !== null) {
            $values['permission'] = $permission;
        }
        if (! DB::connection()->getSchemaBuilder()->hasColumn('vma_menus', 'id')) {
            return $values;
        }
        foreach ($values as $kind => $code) {
            $values[$kind.'_id'] = DB::table('vma_'.$kind.'s')->where(['panel_id' => $panel, 'code' => $code])->value('id');
        }

        return $values;
    }
}
