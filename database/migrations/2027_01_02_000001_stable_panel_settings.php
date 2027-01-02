<?php

use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Panel\SettingsScope;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $panels = new Registry(config('laravel-vben-multi-admin.panels'));
        $name = strtolower(trim((string) config('app.name')));

        DB::transaction(function () use ($panels, $name): void {
            foreach ($panels->all() as $panel) {
                $legacy = Catalog::scope($panel['id'], $name);
                $target = SettingsScope::forPanel($panel['id']);
                foreach (['vma_brands', 'vma_login_policies'] as $table) {
                    $source = DB::table($table)->where('scope', $legacy)->lockForUpdate()->first();
                    if (! $source || DB::table($table)->where('scope', $target)->exists()) {
                        continue;
                    }

                    DB::table($table)->insert([
                        'scope' => $target,
                        'version' => $source->version,
                        'content' => $source->content,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // 回退代码时保留新旧配置，避免误删升级后保存的策略。
    }
};
