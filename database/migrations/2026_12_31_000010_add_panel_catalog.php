<?php

use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\PanelStore;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vma_panels', function (Blueprint $t) {
            $t->string('panel_id', 48)->primary();
            $t->unsignedInteger('user_type')->unique();
            $t->string('name');
        });
        foreach (['permissions', 'menus'] as $kind) {
            Schema::create('vma_'.$kind, function (Blueprint $t) {
                $t->string('panel_id', 48);
                $t->string('code', 150);
                $t->string('label');
                $t->boolean('active')->default(true);
                $t->integer('position')->default(0);
                $t->string('parent_key', 100)->nullable();
                $t->boolean('customized')->default(false);
                $t->primary(['panel_id', 'code']);
                $t->foreign('panel_id')->references('panel_id')->on('vma_panels');
            });
        }
        Schema::create('vma_permission_menus', function (Blueprint $t) {
            $t->string('panel_id', 48);
            $t->string('menu', 150);
            $t->string('permission', 150);
            $t->primary(['panel_id', 'menu']);
            $t->foreign(['panel_id', 'menu'])->references(['panel_id', 'code'])->on('vma_menus');
            $t->foreign(['panel_id', 'permission'])->references(['panel_id', 'code'])->on('vma_permissions');
        });
        Schema::table('vma_roles', fn (Blueprint $t) => $t->unique(['panel', 'id']));
        Schema::create('vma_role_menus', function (Blueprint $t) {
            $t->string('panel_id', 48);
            $t->unsignedBigInteger('role_id');
            $t->string('menu', 150);
            $t->primary(['panel_id', 'role_id', 'menu']);
            $t->foreign(['panel_id', 'menu'])->references(['panel_id', 'code'])->on('vma_menus');
            $t->foreign(['panel_id', 'role_id'])->references(['panel', 'id'])->on('vma_roles')->cascadeOnDelete();
        });
        DB::transaction(fn () => PanelStore::sync(app(Registry::class)->all()));
    }

    public function down(): void
    {
        foreach (['role_menus', 'permission_menus', 'menus', 'permissions', 'panels'] as $table) {
            Schema::dropIfExists('vma_'.$table);
        }
        Schema::table('vma_roles', fn (Blueprint $t) => $t->dropUnique(['panel', 'id']));
    }
};
