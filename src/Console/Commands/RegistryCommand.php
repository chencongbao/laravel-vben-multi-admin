<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Console\Commands;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Console\Command;
use LogicException;
use Throwable;

abstract class RegistryCommand extends Command
{
    protected bool $writes = false;

    final public function handle(): int
    {
        $root = config('laravel-vben-multi-admin.frontend_panels') ?? config('laravel-vben-multi-admin.panels');
        $lock = null;
        try {
            $dry = $this->hasOption('dry-run') && $this->option('dry-run');
            if ($this->writes && ! $dry) {
                if (is_link($root) || is_link($root.'/.install.lock')) {
                    throw new LogicException('Unsafe panel directory');
                }
                $lock = fopen($root.'/.install.lock', 'c');
                if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
                    throw new LogicException('Panel registry busy');
                }
            }
            $registry = new Registry($root);
            $id = $this->hasOption('panel') ? $this->option('panel') : null;
            if ($this->hasOption('panel') && ! $id && ($this->writes || $this->input->hasParameterOption('--panel') || $this->getName() === 'multi-admin:info')) {
                throw new LogicException('Specify --panel');
            }
            $panels = $id !== null ? [$id => $registry->get($id)] : $registry->all();
            if (! $panels) {
                throw new LogicException('Run multi-admin:install first');
            }
            $ok = true;
            foreach ($panels as $panel) {
                if (! $this->process($registry, $panel, $dry)) {
                    $ok = false;
                }
            }

            return $ok ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $this->error($e::class === LogicException::class ? $e->getMessage() : 'Panel command failed. Check configuration, database and filesystem.');

            return self::FAILURE;
        } finally {
            if (is_resource($lock)) {
                fclose($lock);
            }
        }
    }

    abstract protected function process(Registry $registry, array $panel, bool $dry): bool;
}
