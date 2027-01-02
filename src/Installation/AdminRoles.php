<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Installation;

use Chencongbao\LaravelVbenMultiAdmin\Models\Management\Role;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\RoleLinks;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AdminRoles
{
    // Must run in the same transaction as the two verified Admin identities.
    public static function install(string $subject): void
    {
        $scope = ['panel' => 'admin', 'subject' => $subject];
        $roles = DB::table('vma_roles')->where($scope)->lockForUpdate()->get()->keyBy('code');
        foreach ([Role::SUPER_ADMIN => ['1', '超级管理员'], Role::ADMIN => ['2', '管理员']] as $code => [$account,$label]) {
            $role = $roles->get($code);
            if (! $role && $code === Role::ADMIN) {
                foreach (['operator' => '管理账号', 'preview' => '系统管理员'] as $old => $name) {
                    $legacy = $roles->get($old);
                    if (! $legacy || $legacy->managed || $legacy->label !== $name) {
                        continue;
                    }
                    $attached = DB::table('vma_role_users')->where('role_id', $legacy->id)->pluck('account')->all();
                    if ($attached !== ['2']) {
                        continue;
                    }
                    DB::table('vma_roles')->where('id', $legacy->id)->update(['code' => $code, 'label' => $label, 'managed' => true]);
                    $role = $legacy;
                    break;
                }
            }
            if ($role) {
                $links = DB::table('vma_role_users')->where('role_id', $role->id)->pluck('account')->all();
                if (! in_array($account, $links, true) || ($code === Role::SUPER_ADMIN && ($role->managed || ! $role->active || $links !== ['1']))) {
                    throw new RuntimeException('Reserved Admin role conflict. Review role assignments before installing.');
                }

                continue;
            }
            $id = DB::table('vma_roles')->insertGetId($scope + ['code' => $code, 'label' => $label, 'managed' => $code === Role::ADMIN]);
            RoleLinks::attach(['account' => $account, 'role_id' => $id]);
        }
    }
}
