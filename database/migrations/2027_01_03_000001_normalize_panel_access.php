<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['roles', 'permissions', 'menus', 'role_users', 'role_permissions', 'role_menus', 'permission_menus'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::create('vma_next_'.$name, function (Blueprint $t) use ($name) {
                if (DB::getDriverName() === 'mysql') {
                    $t->collation = 'utf8mb4_0900_bin';
                }
                if (in_array($name, ['roles', 'permissions', 'menus'], true)) {
                    $this->definition($t, $name);
                } else {
                    $this->pivot($t, $name);
                }
                $t->timestamp('created_at')->useCurrent();
                $t->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            });
        }
        DB::transaction(function () {
            foreach (self::TABLES as $name) {
                $from = $name === 'role_users' ? 'user_roles' : $name;
                $source = DB::table('vma_'.$from);
                $dest = DB::table('vma_next_'.$name);
                foreach ($source->lockForUpdate()->cursor() as $record) {
                    $row = (array) $record;
                    if (isset($row['role_id'])) {
                        $row['panel_id'] ??= DB::table('vma_next_roles')->where('id', $row['role_id'])->value('panel');
                    }
                    if (isset($row['menu'])) {
                        $row['menu_id'] = DB::table('vma_next_menus')->where(['panel_id' => $row['panel_id'], 'code' => $row['menu']])->value('id');
                    }
                    if (isset($row['permission'])) {
                        $key = $row['permission'];
                        if ($name === 'role_permissions') {
                            $prefix = $row['panel_id'].'.';
                            if (! str_starts_with($key, $prefix)) {
                                throw new RuntimeException('Cross-panel legacy grant');
                            }
                            $key = substr($key, strlen($prefix));
                        }
                        $target = ['panel_id' => $row['panel_id'], 'code' => $key];
                        $row['permission_id'] = DB::table('vma_next_permissions')->where($target)->value('id') ?? DB::table('vma_next_permissions')->insertGetId($target + ['label' => $key, 'active' => false]);
                    }
                    $dest->insert($row);
                }
                if ($dest->count() !== $source->count()) {
                    throw new RuntimeException('Access migration count mismatch');
                }
            }
            if (DB::getDriverName() !== 'mysql') {
                $this->swap();
            }
        }, 1);
        if (DB::getDriverName() === 'mysql') {
            $this->swap();
        }
    }

    private function definition(Blueprint $t, string $name): void
    {
        $t->id();
        $role = $name === 'roles';
        $panel = $role ? 'panel' : 'panel_id';
        $t->string($panel, 48);
        $t->string('code', $role ? 80 : 150);
        $t->boolean('active')->default(true);
        $t->boolean('status')->storedAs('active');
        $t->unique([$panel, 'id']);
        if ($role) {
            $t->string('subject', 100);
            $t->string('label', 80)->nullable();
            $t->json('menu_paths')->nullable();
            $t->boolean('managed')->default(false);
            $t->unique(['panel', 'subject', 'code']);
            $t->string('panel_id', 48)->storedAs('panel');
            $t->boolean('is_system')->storedAs('NOT managed');
        } else {
            $t->foreign('panel_id')->references('panel_id')->on('vma_panels');
            $t->string('label');
            $t->integer('position')->default(0);
            $t->string('parent_key', 100)->nullable();
            $t->boolean('customized')->default(false);
            $t->unique(['panel_id', 'code']);
            $t->unique(['panel_id', 'id', 'code']);
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->foreign(['panel_id', 'parent_id'])->references(['panel_id', 'id'])->on('vma_next_'.$name);
            $t->integer('order')->storedAs('position');
        }
        if ($name === 'menus') {
            $t->string('uri', 150)->storedAs('code');
            $t->string('title')->storedAs('label');
            $t->string('icon')->nullable();
            $t->boolean('show')->default(true);
        } else {
            $t->string('slug', 150)->storedAs('code');
            $t->string('name')->storedAs('label');
            if (! $role) {
                $t->string('http_method')->nullable();
                $t->text('http_path')->nullable();
                $t->string('qualified', 200)->storedAs(DB::getDriverName() === 'mysql' ? "concat(panel_id,'.',code)" : "panel_id || '.' || code");
                $t->unique(['panel_id', 'id', 'qualified']);
            }
        }
    }

    private function pivot(Blueprint $t, string $name): void
    {
        $t->string('panel_id', 48);
        $pk = ['panel_id'];
        foreach (explode('_', rtrim($name, 's')) as $kind) {
            if ($kind === 'user') {
                $t->string('account', 100);
                $t->string('user_id', 100)->storedAs('account');
                $pk[] = 'account';

                continue;
            }
            $id = $kind.'_id';
            $t->unsignedBigInteger($id);
            $pk[] = $id;
            if ($kind === 'role') {
                $t->foreign(['panel_id', $id])->references(['panel', 'id'])->on('vma_next_roles')->cascadeOnDelete();
            } else {
                $qualified = $name === 'role_permissions';
                $t->string($kind, $qualified ? 200 : 150);
                $t->foreign(['panel_id', $id, $kind], 'fk_'.$name.'_'.$kind)->references(['panel_id', 'id', $qualified ? 'qualified' : 'code'])->on('vma_next_'.$kind.'s');
            }
        }
        $t->primary($pk);
        if ($name === 'permission_menus') {
            $t->unique(['panel_id', 'menu_id']);
        }
    }

    private function swap(): void
    {
        $pairs = [];
        foreach (self::TABLES as $name) {
            $old = $name === 'role_users' ? 'user_roles' : $name;
            $pairs['vma_'.$old] = 'vma_prev_'.$old;
            $pairs['vma_next_'.$name] = 'vma_'.$name;
        }
        if (DB::getDriverName() === 'mysql') {
            DB::statement('RENAME TABLE '.implode(', ', array_map(fn ($a, $b) => "$a TO $b", array_keys($pairs), $pairs)));

            return;
        }
        foreach ($pairs as $a => $b) {
            Schema::rename($a, $b);
        }
    }

    public function down(): void
    {

        foreach (array_reverse(self::TABLES) as $name) {
            $old = $name === 'role_users' ? 'user_roles' : $name;
            DB::table('vma_prev_'.$old)->delete();
        }
        foreach (self::TABLES as $name) {
            $old = $name === 'role_users' ? 'user_roles' : $name;
            $columns = Schema::getColumnListing('vma_prev_'.$old);
            DB::table('vma_prev_'.$old)->insertUsing($columns, DB::table('vma_'.$name)->select($columns));
        }
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::drop('vma_'.$name);
        }
        foreach (self::TABLES as $name) {
            $old = $name === 'role_users' ? 'user_roles' : $name;
            Schema::rename('vma_prev_'.$old, 'vma_'.$old);
        }
    }
};
