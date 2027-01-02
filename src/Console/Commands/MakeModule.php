<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Console\Commands;

use Chencongbao\LaravelVbenMultiAdmin\Installation\PanelGenerator;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use LogicException;

class MakeModule extends RegistryCommand
{
    protected $signature = 'multi-admin:make-module {name} {--panel=} {--dry-run}';

    protected $description = '生成默认关闭的业务模块并同步权限定义';

    protected bool $writes = true;

    protected function process(Registry $registry, array $panel, bool $dry): bool
    {
        $type = $this->hasOption('type') ? ($this->option('type') ?? '') : null;
        if ($type === null && ! $dry && app()->routesAreCached()) {
            throw new LogicException('Clear route cache before generating modules');
        }
        $path = app(PanelGenerator::class)->generate(dirname($registry->directory($panel['id'])), $registry, $panel, $this->argument('name'), $type, $dry);
        $this->info(($dry ? 'Preview ' : 'Created ').$path);

        return true;
    }
}
