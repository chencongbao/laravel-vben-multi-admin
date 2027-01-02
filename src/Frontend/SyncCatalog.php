<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\PanelStore;
use Illuminate\Console\Command;

final class SyncCatalog extends Command
{
    protected $signature = 'multi-admin:sync-catalog {--dry-run}';

    protected $description = '同步已注册后台的菜单和权限定义，保留已有授权';

    public function handle(): int
    {
        $root = config('laravel-vben-multi-admin.frontend_panels') ?? config('laravel-vben-multi-admin.panels');
        $panels = (new Registry($root))->all();
        if ($this->option('dry-run')) {
            foreach ($panels as $id => $panel) {
                $this->line(sprintf('%s: %d menus, %d permissions', $id, count(PanelStore::menus($panel)), count($panel['permissions'])));
            }

            return self::SUCCESS;
        }
        PanelStore::install($panels);
        $this->info('Synced: '.implode(', ', array_keys($panels)));

        return self::SUCCESS;
    }
}
