<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Child tables first. Never remove tables by prefix.
    private const TABLES = [
        'permission_menus' => 'permission_id',
        'role_menus' => 'menu_id',
        'role_permissions' => 'permission_id',
        'user_roles' => 'user_id',
        'menus' => 'uri',
        'permissions' => 'qualified',
        'roles' => 'is_system',
    ];

    public function up(): void
    {
        $obsolete = [];
        foreach (self::TABLES as $name => $column) {
            $current = $name === 'user_roles' ? 'role_users' : $name;
            if (! Schema::hasColumn('vma_'.$current, $column)) {
                throw new RuntimeException("Incomplete access schema: vma_$current.$column");
            }
            $previous = 'vma_prev_'.$name;
            if (Schema::hasTable($previous)) {
                $obsolete[] = $previous;
            }
        }
        foreach ($obsolete as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        // Historical snapshots are never generated again.
    }
};
