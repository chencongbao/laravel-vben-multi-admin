<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models\Management\Role;
use Illuminate\Support\Facades\DB;
use LogicException;

final class Catalog
{
    public const OPERATIONS = [
        'settings' => ['read', 'edit'],
        'users' => ['read', 'create', 'edit', 'assign', 'batch'],
        'roles' => ['read', 'create', 'edit', 'grant', 'menus', 'batch'],
        'permissions' => ['read', 'edit'],
        'menus' => ['read', 'edit'],
    ];

    public static function logGrants(array $sources): array
    {
        $grants = [];
        foreach (array_keys($sources) as $panel) {
            foreach (['operation', 'login'] as $kind) {
                $grants["audit.$panel.$kind"] = 'permission.audit_'.str_replace('-', '_', $panel).'_'.$kind;
            }
        }

        return $grants;
    }

    public static function definitions(): array
    {
        $out = [];
        $operations = self::OPERATIONS + [
            'security' => ['read', 'edit'], 'brand' => ['read', 'edit'], 'smtp' => ['read', 'edit', 'test'],
            'devices' => ['read', 'revoke'],
        ];
        $operations['users'][] = 'invite';
        foreach (['users', 'roles', 'login', 'operation'] as $kind) {
            $operations[$kind][] = 'statistics';
            $operations[$kind][] = 'analysis';
        }
        foreach ($operations as $resource => $ops) {
            foreach ($ops as $op) {
                $out["manage.$resource.$op"] = "permission.manage_{$resource}_{$op}";
            }
        }

        return $out;
    }

    public static function validate(array $p, array $permissions): void
    {
        $ordinary = $p['delegable'] ?? [];
        if (! is_array($ordinary) || ! array_is_list($ordinary)) {
            throw new LogicException('Invalid delegation rules');
        }
        foreach ($ordinary as $key) {
            if (! is_string($key) || (str_starts_with($key, 'manage.') || str_starts_with($key, 'audit.')) || ! isset($permissions[$key])) {
                throw new LogicException('Invalid delegation key');
            }
        }
        foreach (array_keys($permissions) as $key) {
            if ((str_starts_with($key, 'manage.') || str_starts_with($key, 'audit.'))) {
                throw new LogicException('Reserved permission namespace');
            }
        }
    }

    public static function isSuperAdmin(array $panel, string $subject, object $account): bool
    {
        return $panel['id'] === 'admin' && ($panel['management'] ?? false) === true
            && ($panel['super_admin_subject'] ?? null) === $subject
            && (string) ($account->id ?? '') === '1' && ($account->username ?? null) === 'cmsadmin'
            && (bool) ($account->protected ?? false)
            && DB::table('vma_roles as r')->join('vma_role_users as u', 'u.role_id', '=', 'r.id')
                ->where(['u.panel_id' => 'admin', 'r.panel' => 'admin', 'r.subject' => $subject, 'r.code' => Role::SUPER_ADMIN, 'r.active' => true, 'r.managed' => false, 'u.account' => '1'])->exists();
    }

    public static function scope(string $panel, string $subject): string
    {
        return hash('sha256', json_encode([$panel, $subject], JSON_THROW_ON_ERROR));
    }

    public static function revision(string $scope): int
    {
        return (int) (DB::table('vma_revisions')->where('scope', $scope)->value('revision') ?? 1);
    }

    public static function lock(string $scope): void
    {
        DB::table('vma_revisions')->insertOrIgnore(['scope' => $scope]);
        DB::table('vma_revisions')->where('scope', $scope)->lockForUpdate()->firstOrFail();
    }

    public static function resolve(array $p, ?string $scope): array
    {
        $id = $p['id'];
        $target = ['panel_id' => $id];
        $stored = DB::table('vma_panels')->where($target)->first();
        if (! $stored || (int) $stored->user_type !== $p['user_type']) {
            throw new Denied('invalid_target');
        }
        $settings = $scope === null ? collect() : DB::table('vma_settings')->where('scope', $scope)->get()->keyBy(fn ($s) => $s->resource.':'.$s->item);
        $definitions = DB::table('vma_permissions')->where($target)->get()->keyBy('code');
        $permissions = [];
        foreach ($p['permissions'] as $key => $label) {
            $reserved = str_starts_with($key, 'manage.') || str_starts_with($key, 'audit.');
            $base = $definitions->get($key);
            $row = $settings->get('permissions:'.$key);
            $permissions[$key] = ['id' => $key, 'record_id' => $base->id ?? null, 'label' => $row->label ?? $base->label ?? $label,
                'group' => PanelStore::group($key), 'reserved' => $reserved,
                'active' => $reserved || (($base->active ?? true) && ($row->active ?? true))];
            if (! $permissions[$key]['active']) {
                unset($p['permissions'][$key]);
            }
        }
        $definitions = DB::table('vma_menus')->where($target)->get()->keyBy('code');
        $bindings = DB::table('vma_permission_menus')->where($target)->pluck('permission', 'menu');
        $menus = [];
        foreach (PanelStore::menus($p) as $i => $entry) {
            $key = $entry['path'];
            $base = $definitions->get($key);
            if ($base && $bindings->get($key) !== $entry['permission']) {
                throw new Denied('unmanaged_definition');
            }
            $row = $settings->get('menus:'.$key);
            $menus[$key] = ['id' => $key, 'record_id' => $base->id ?? null, 'label' => $row->label ?? $base->label ?? $entry['title'],
                'group' => $entry['parent'] ?? 'workspace', 'permission' => $entry['permission'],
                'active' => (bool) (($base->show ?? true) && ($base->active ?? true) && ($row->active ?? true)),
                'position' => (int) ($row->position ?? $base->position ?? $i)];
        }
        uasort($menus, fn ($a, $b) => $a['position'] <=> $b['position']);
        $p['menus'] = [];
        foreach ($menus as $entry) {
            if ($entry['active'] && ! str_starts_with($entry['id'], '_/')) {
                $p['menus'][] = ['title' => $entry['label'], 'permission' => $entry['permission'], 'path' => $entry['id']];
            }
        }
        $p['catalog'] = compact('permissions', 'menus');

        return $p;
    }
}
