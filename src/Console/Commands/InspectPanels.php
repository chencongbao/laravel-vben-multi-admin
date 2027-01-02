<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Console\Commands;

use Chencongbao\LaravelVbenMultiAdmin\Installation\PanelHealth;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;

class InspectPanels extends RegistryCommand
{
    protected $signature = 'multi-admin:list';

    protected $description = '列出已安装后台与启用状态';

    protected function process(Registry $registry, array $panel, bool $dry): bool
    {
        $this->line(sprintf('%s [%s] type=%d %s %s %s', $panel['id'], $panel['enabled'] ? 'enabled' : 'disabled', $panel['user_type'], $panel['domain'] ?? '-', $panel['path'], $panel['api_prefix']));
        if ($this->getName() === 'multi-admin:info') {
            $this->line(sprintf('name=%s permissions=%d menus=%d business_routes=%d', $panel['name'], count($panel['permissions']), count($panel['menus']), count($panel['business'])));
            $this->line('Modules: '.implode(', ', array_keys(array_filter($panel['modules']))));
        }
        if ($this->getName() === 'multi-admin:doctor') {
            $errors = app(PanelHealth::class)->issues($panel);
            foreach ($errors as $error) {
                $this->error($error);
            }
            if (! $errors) {
                $this->info('Ready');
            }

            return ! $errors;
        }

        return true;
    }
}
