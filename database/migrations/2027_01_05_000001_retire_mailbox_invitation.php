<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $permissions = DB::table('vma_permissions')
                ->where('code', 'manage.users.invite')
                ->lockForUpdate()
                ->get(['id', 'panel_id']);

            foreach ($permissions as $permission) {
                $key = ['panel_id' => $permission->panel_id, 'permission_id' => $permission->id];
                DB::table('vma_role_permissions')->where($key)->delete();
                DB::table('vma_permission_menus')->where($key)->delete();
                DB::table('vma_permissions')->where('panel_id', $permission->panel_id)->where('id', $permission->id)->delete();
            }
        });
    }

    public function down(): void
    {
        // Retired privileges must never be re-granted automatically.
    }
};
