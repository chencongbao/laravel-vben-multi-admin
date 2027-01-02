<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Installation;

use Chencongbao\LaravelVbenMultiAdmin\Models\Management\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AdminSeeder
{
    public const ACCOUNTS = [1 => 'cmsadmin', 2 => 'admin'];

    public static function initialized(string $subject): bool
    {
        if (! DB::table('users')->exists()) {
            return false;
        }
        foreach (self::ACCOUNTS as $id => $name) {
            $user = User::panelClass()::find($id);
            if (! $user || $user->username !== $name || $user->user_type !== 1 || $user->subject !== $subject ||
                $user->adminUser?->organization_id !== $subject) {
                throw new RuntimeException('Existing identities do not match Admin. No account was modified.');
            }
        }

        return true;
    }

    public static function seed(string $subject, #[\SensitiveParameter] array $secrets): void
    {
        DB::transaction(function () use ($subject, $secrets) {
            if (self::initialized($subject)) {
                return;
            }
            foreach (self::ACCOUNTS as $id => $name) {
                $user = User::panelClass()::forceCreate(['id' => $id, 'username' => $name, 'nickname' => $id === 1 ? '超级管理员' : '管理账号', 'subject' => $subject, 'status' => true, 'user_type' => 1, 'password' => bcrypt($secrets[$name])]);
                $user->adminUser()->forceCreate(['organization_id' => $subject]);
            }
            $role = DB::table('vma_roles')->insertGetId(['panel' => 'admin', 'subject' => $subject, 'code' => 'operator', 'label' => '管理账号']);
            DB::table('vma_user_roles')->insert(['account' => '2', 'role_id' => $role]);
            DB::table('vma_role_permissions')->insert(['role_id' => $role, 'permission' => 'admin.workspace.read']);
        });
    }
}
