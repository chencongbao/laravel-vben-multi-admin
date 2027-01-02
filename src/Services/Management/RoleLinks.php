<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Illuminate\Support\Facades\DB;
use LogicException;

final class RoleLinks
{
    public static function attach(array $link): void
    {
        $panel = self::panel($link['role_id']);
        DB::table('vma_role_users')->insert(['panel_id' => $panel, 'role_id' => $link['role_id'], 'account' => (string) $link['account']]);
    }

    public static function grant(array $link, bool $ignoreDuplicate = false): void
    {
        $panel = self::panel($link['role_id']);
        $key = $link['permission'];
        if (! str_starts_with($key, $panel.'.')) {
            throw new LogicException('Permission outside role panel');
        }
        $code = substr($key, strlen($panel) + 1);
        $target = ['panel_id' => $panel, 'code' => $code];
        $id = DB::table('vma_permissions')->where($target)->value('id');
        if (! $id) {
            // Dynamic registered log sources and preserved historical grants.
            $id = DB::table('vma_permissions')->insertGetId($target + ['label' => $code]);
        }
        $row = ['role_id' => $link['role_id'], 'panel_id' => $panel, 'permission_id' => $id, 'permission' => $key];
        if ($ignoreDuplicate && DB::table('vma_role_permissions')->where($row)->exists()) {
            return;
        }
        DB::table('vma_role_permissions')->insert($row);
    }

    private static function panel(int $role): string
    {
        return DB::table('vma_roles')->where('id', $role)->value('panel') ?? throw new LogicException('Unknown role');
    }
}
