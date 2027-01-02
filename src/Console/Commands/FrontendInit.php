<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Console\Commands;

use Chencongbao\LaravelVbenMultiAdmin\Frontend\PanelStarter;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;

final class FrontendInit extends RegistryCommand
{
    protected $signature = 'multi-admin:frontend-init {--panel=} {--dry-run}';

    protected $description = 'Create an independent Vben frontend for an existing panel';

    protected bool $writes = true;

    protected function process(Registry $registry, array $panel, bool $dry): bool
    {
        app(PanelStarter::class)->create(resource_path('panels'), $panel, $dry);
        $this->info(($dry ? 'Would create ' : 'Created ').'resources/panels/'.$panel['id']);

        return true;
    }
}
