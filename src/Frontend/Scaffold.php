<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

use Chencongbao\LaravelVbenMultiAdmin\Management\PanelStore;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

abstract class Scaffold extends Command
{
    public function handle(): int
    {
        $root = config('laravel-vben-multi-admin.frontend_panels') ?? config('laravel-vben-multi-admin.panels');
        $install = $this->getName() === 'multi-admin:install';
        $name = $install ? 'Admin' : $this->argument('name');
        try {
            if (! preg_match('/^[A-Z][A-Za-z0-9]{0,47}$/D', $name)) {
                throw new RuntimeException('Use a StudlyCase panel name');
            }
            $registry = new Registry($root);
            $target = $root.'/'.$name;
            if (file_exists($target) || is_link($target)) {
                if ($install && isset($registry->all()['admin'])) {
                    $this->info('Admin already installed. Configuration preserved.');

                    return self::SUCCESS;
                }
                throw new RuntimeException('Directory already exists');
            }
            $id = Str::kebab($name);
            $source = dirname(__DIR__, 2).'/stubs/Panels/Admin';
            $p = require $source.'/panel.php';
            if (! $install) {
                $type = $this->option('user-type');
                if (! preg_match('/^[1-9][0-9]{0,4}$/D', (string) $type) || (int) $type > 65535) {
                    throw new RuntimeException('Provide --user-type with a unique positive numeric value');
                }
                $p = ['id' => $id, 'name' => $this->option('label') ?? $name, 'path' => $this->option('path') ?? '/'.$id, 'api_prefix' => $this->option('api-prefix') ?? '/api/'.$id, 'user_type' => (int) $type, 'management' => false, 'delegable' => []];
            }
            File::ensureDirectoryExists($root);
            $stage = $root.'/.setup-'.bin2hex(random_bytes(8));
            File::ensureDirectoryExists($stage);
            try {
                if (! File::copyDirectory($source, $stage.'/'.$name)) {
                    throw new RuntimeException('Cannot create configuration');
                }
                if (! $install) {
                    File::put($stage.'/'.$name.'/panel.php', "<?php\n\nreturn ".var_export($p, true).";\n");
                }
                new Registry($stage);
                $lock = fopen($root.'/.install.lock', 'c');
                if (! $lock || ! flock($lock, LOCK_EX)) {
                    throw new RuntimeException('Cannot lock panel registry');
                }
                try {
                    foreach ((new Registry($root))->all() as $other) {
                        if ($other['id'] === $id || $other['user_type'] === $p['user_type']) {
                            throw new RuntimeException('Panel id or user type already used');
                        }
                        Registry::checkPaths($p, $other);
                    }
                    $created = $stage.'/'.$name;
                    if (file_exists($target) || ! rename($created, $target)) {
                        throw new RuntimeException('Cannot install panel');
                    }
                    try {
                        $panels = (new Registry($root))->all();
                        PanelStore::install($panels);
                    } catch (Throwable $failure) {
                        if (! rename($target, $created)) {
                            throw new RuntimeException('Database sync failed. Check the new panel directory.');
                        }
                        throw new RuntimeException('Catalog sync failed. Check migrations and panel identity.', previous: $failure);
                    }
                } finally {
                    fclose($lock);
                }
            } finally {
                File::deleteDirectory($stage);
            }
            $this->info("Created $name. Configure identity and permissions before use. No accounts created.");

            $this->info("Admin audit permissions: admin.audit.$id.operation, admin.audit.$id.login. No role grants changed.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
