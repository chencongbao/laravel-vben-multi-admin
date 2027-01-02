<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\PanelStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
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
            if (is_link($root) || is_link($root.'/.install.lock')) {
                throw new RuntimeException('Unsafe registry path');
            }
            if (! preg_match('/^[A-Z][A-Za-z0-9]{0,47}$/D', $name)) {
                throw new RuntimeException('Use a StudlyCase panel name');
            }
            $registry = new Registry($root);
            if (! $install && (strtolower($name) === 'admin' || $this->option('user-type') === '1')) {
                throw new RuntimeException('Admin and user type 1 are reserved');
            }
            $target = $root.'/'.$name;
            if (file_exists($target) || is_link($target)) {
                if ($install && isset($registry->all()['admin'])) {
                    $this->syncExisting($root);
                    $this->info('Admin already installed. Configuration preserved.');

                    return self::SUCCESS;
                }
                throw new RuntimeException('Directory already exists');
            }
            $id = Str::kebab($name);
            $source = dirname(__DIR__, 2).'/stubs/Panels/Admin';
            $p = require $source.'/panel.php';
            if ($install) {
                $p += ['login_captcha' => true, 'security_subject' => 'platform', 'super_admin_subject' => 'platform'];
                $p['name'] = $this->option('name') ?? $p['name'];
                $p['path'] = '/'.trim($this->option('path') ?? $p['path'], '/');
            } else {
                $type = $this->option('user-type');
                if (! preg_match('/^[1-9][0-9]{0,4}$/D', (string) $type) || (int) $type > 65535) {
                    throw new RuntimeException('Provide --user-type with a unique positive numeric value');
                }
                $p = ['enabled' => false, 'login_captcha' => true, 'id' => $id, 'name' => $this->option('label') ?? $name, 'path' => '/'.ltrim($this->option('path') ?? $id, '/'), 'api_prefix' => '/'.ltrim($this->option('api-prefix') ?? 'api/'.$id, '/'), 'user_type' => (int) $type, 'management' => false, 'delegable' => []];
                foreach (['domain' => 'domain', 'app-name' => 'app_name'] as $option => $key) {
                    if ($this->option($option) !== null) {
                        $p[$key] = $this->option($option);
                    }
                }
                if ($this->option('provider') !== null) {
                    $p['auth'] = ['provider' => $this->option('provider')];
                }
                if (app()->routesAreCached() && ! $this->option('dry-run')) {
                    throw new RuntimeException('Clear route cache before creating a panel');
                }
            }
            $dry = ! $install && $this->option('dry-run');
            if (! $dry) {
                File::ensureDirectoryExists($root);
            }
            $stage = ($dry ? sys_get_temp_dir() : $root).'/.setup-'.bin2hex(random_bytes(8));
            File::ensureDirectoryExists($stage);
            try {
                if (! File::copyDirectory($source, $stage.'/'.$name)) {
                    throw new RuntimeException('Cannot create configuration');
                }
                $written = File::put($stage.'/'.$name.'/panel.php', "<?php\n\nreturn ".var_export($p, true).";\n");
                if (! $written) {
                    throw new RuntimeException('Cannot write panel configuration');
                }
                if (! $install) {
                    File::ensureDirectoryExists($stage.'/'.$name.'/routes');
                    foreach (['security.php', 'routes/api.php'] as $relative) {
                        if (! File::put($stage.'/'.$name.'/'.$relative, "<?php\n\nreturn [];\n")) {
                            throw new RuntimeException('Cannot initialize panel files');
                        }
                    }
                }
                new Registry($stage);
                if ($dry) {
                    $this->validateIdentity($registry, $p);
                    $this->info("Preview $id ".$p['path'].' '.$p['api_prefix'].' (disabled)');

                    return self::SUCCESS;
                }
                $lock = fopen($root.'/.install.lock', 'c');
                if (! $lock || ! flock($lock, LOCK_EX)) {
                    throw new RuntimeException('Cannot lock panel registry');
                }
                try {
                    $this->validateIdentity(new Registry($root), $p);
                    $created = $stage.'/'.$name;
                    if (file_exists($target) || is_link($target) || ! rename($created, $target)) {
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
            if ($install) {
                return self::SUCCESS;
            }
            $this->info("Created $name (disabled). Configure identity and permissions before use. No accounts created.");

            $this->info("Admin audit permissions: admin.audit.$id.operation, admin.audit.$id.login. No role grants changed.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error(in_array($e::class, [RuntimeException::class, \LogicException::class], true) ? $e->getMessage() : 'Check panel configuration and database.');

            return self::FAILURE;
        }
    }

    private function syncExisting(string $root): void
    {
        $lock = fopen($root.'/.install.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Panel registry busy');
        }
        try {
            PanelStore::install((new Registry($root))->all());
        } finally {
            fclose($lock);
        }
    }

    private function validateIdentity(Registry $registry, array $panel): void
    {
        foreach ($registry->all() as $other) {
            if ($other['id'] === $panel['id'] || $other['user_type'] === $panel['user_type']) {
                throw new RuntimeException('Panel id or user type already used');
            }
            Registry::checkPaths($panel, $other);
        }
        if ($panel['id'] !== 'admin' && ! config('laravel-vben-multi-admin.preview_catalog') && DB::table('vma_panels')->where('panel_id', $panel['id'])->orWhere('user_type', $panel['user_type'])->exists()) {
            throw new RuntimeException('Existing database identity. Restore the original panel instead.');
        }
    }
}
