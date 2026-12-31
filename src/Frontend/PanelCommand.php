<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Console\Command;
use Throwable;

abstract class PanelCommand extends Command
{
    protected function root(): string
    {
        return config('laravel-vben-multi-admin.frontend_panels') ?? config('laravel-vben-multi-admin.panels');
    }

    public function handle(): int
    {
        try {
            $registry = new Registry($this->root());
            $id = $this->option('panel');
            $action = explode(':', $this->getName())[1];
            if ($this->input->hasParameterOption('--panel') && ! $id) {
                throw new \RuntimeException('Missing panel id');
            }
            $version = $this->hasOption('version-id') ? $this->option('version-id') : null;
            if ($this->input->hasParameterOption('--version-id') && ! $version) {
                throw new \RuntimeException('Missing version');
            }
            if (($action === 'rollback' || $version !== null) && ! $id) {
                throw new \RuntimeException('Specify --panel for a rollback or explicit version');
            }
            $panels = $id !== null ? [$registry->get($id)] : $registry->all();
            if (! $panels) {
                throw new \RuntimeException('No panels configured');
            }
            foreach ($panels as $panel) {
                $release = new Releases($panel);
                if ($action === 'versions') {
                    $s = $release->state();
                    $this->line($panel['id'].' current='.($s['current'] ?? '-').' previous='.($s['previous'] ?? '-').' latest='.($s['latest'] ?? '-'));
                    $this->table(['UTC', 'Action', 'Version', 'Active'], array_reverse($s['history']));

                    continue;
                }
                $target = $release->run($action, $version);
                $this->info($panel['id'].' '.$action.' '.$target);
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
