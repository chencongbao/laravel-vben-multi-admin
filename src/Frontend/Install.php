<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AuditSink;
use Chencongbao\LaravelVbenMultiAdmin\Installation\AdminSeeder;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\PanelDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

final class Install extends Scaffold
{
    protected $signature = 'multi-admin:install {--check} {--path=} {--name=} {--skip-frontend}';

    protected $description = '安装 Admin、初始化账号并发布预构建界面，保留已有配置和数据';

    /** @return array<string, string> */
    private function initialPasswords(): array
    {
        $secrets = [];
        $minimum = $this->laravel->isProduction() ? 14 : 10;
        foreach (AdminSeeder::ACCOUNTS as $name) {
            // 只从当前进程或隐藏输入读取，避免密码进入 Laravel 配置缓存。
            $value = getenv(strtoupper($name).'_INITIAL_PASSWORD', true);
            if ($value === false && $this->input->isInteractive()) {
                $value = $this->secret("Initial password for $name", false);
                if (! is_string($value) || $value !== $this->secret("Confirm password for $name", false)) {
                    throw new RuntimeException('Passwords do not match.');
                }
            }
            if (! is_string($value) || strlen($value) < $minimum || strlen($value) > 64 || in_array($value, $secrets, true)) {
                throw new RuntimeException('Supply two distinct initial passwords (10–64 bytes, production minimum 14).');
            }
            $secrets[$name] = $value;
        }

        return $secrets;
    }

    public function handle(): int
    {
        $lock = null;
        try {
            $root = config('laravel-vben-multi-admin.frontend_panels') ?? config('laravel-vben-multi-admin.panels');
            $provider = app(Registry::class)->all()['admin']['auth']['provider'] ?? config('laravel-vben-multi-admin.identity_provider');
            if ($provider !== PanelDirectory::class) {
                $this->warn('Custom identity provider: configuration only. Host manages users and migrations.');

                return $this->option('check') ? self::SUCCESS : parent::handle();
            }
            $check = $this->option('check');
            if (! $check) {
                $lock = fopen(storage_path('framework/cache/multi-admin-install.lock'), 'c');
                if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
                    throw new RuntimeException('Another installation is running.');
                }
            }
            if (! config('app.key') || app()->configurationIsCached() || app()->routesAreCached()) {
                throw new RuntimeException('Set APP_KEY and clear route/config caches before installation.');
            }
            if (app()->isProduction() && ! app()->bound(AuditSink::class)) {
                throw new RuntimeException('Configure the required production AuditSink first.');
            }
            $package = dirname(__DIR__, 2);
            $existing = (new Registry($root))->all();
            $panel = $existing['admin'] ?? require $package.'/stubs/Panels/Admin/panel.php';
            if (! isset($existing['admin'])) {
                $panel += ['login_captcha' => true, 'security_subject' => 'platform', 'super_admin_subject' => 'platform'];
                $panel['path'] = '/'.trim($this->option('path') ?? $panel['path'], '/');
                $panel['name'] = $this->option('name') ?? $panel['name'];
                if (! trim($panel['name']) || ! preg_match('~^(/[a-z0-9][a-z0-9_-]*)+$~D', $panel['path'])) {
                    throw new RuntimeException('Invalid Admin name or path.');
                }
                Registry::checkPaths(['path' => $panel['path']], ['api_prefix' => $panel['api_prefix']]);
                Registry::checkPaths($panel, ['path' => '/vendor/multi-admin']);
                foreach ($existing as $other) {
                    Registry::checkPaths($panel, $other);
                    if ($other['user_type'] === 1) {
                        throw new RuntimeException('Admin user type already in use.');
                    }
                }
            }
            $subject = $panel['super_admin_subject'] ?? null;
            if (! $subject || $panel['user_type'] !== 1 || ! ($panel['management'] ?? false)) {
                throw new RuntimeException('Existing Admin configuration needs user_type 1, management and super_admin_subject.');
            }
            if (($panel['login_captcha'] ?? false) && ! extension_loaded('gd')) {
                throw new RuntimeException('Enable PHP GD for login captcha.');
            }
            $release = new Releases($panel);
            if (! $this->option('skip-frontend')) {
                if ($check) {
                    $this->info('Bundled Admin '.$release->prebuilt());
                }
                if ($release->state()['current']) {
                    $release->entry();
                } elseif (! $check) {
                    $release->prebuilt();
                }
            }
            if (Schema::hasTable('personal_access_tokens') && ! Schema::hasColumns('personal_access_tokens', ['tokenable_id', 'tokenable_type', 'token', 'expires_at', 'abilities', 'name', 'last_used_at', 'created_at', 'updated_at', 'id'])) {
                throw new RuntimeException('Incompatible Sanctum token table.');
            }
            $ready = false;
            if (Schema::hasTable('users')) {
                if (Schema::hasTable('admin_users') && Schema::hasColumns('users', ['username', 'subject', 'nickname', 'status', 'login_white_ip', 'user_type'])) {
                    if (! Schema::hasTable('migrations') || ! DB::table('migrations')->where('migration', '2026_12_31_100000_extend_users')->exists()) {
                        throw new RuntimeException('Existing identity schema has no matching migration record. Verify its ownership before installing.');
                    }
                    $ready = AdminSeeder::initialized($subject);
                } elseif (DB::table('users')->exists() || ! Schema::hasColumns('users', ['id', 'name', 'email', 'password', 'email_verified_at', 'created_at', 'updated_at']) || Schema::hasColumn('users', 'username') || Schema::hasTable('admin_users')) {
                    throw new RuntimeException('Existing users require a reviewed mapping. No identities were imported.');
                }
            }
            if (! $ready && Schema::hasTable('vma_user_roles') && DB::table('vma_user_roles')->exists()) {
                throw new RuntimeException('Unmapped role assignments found. Review existing identities first.');
            }
            if ($check) {
                $this->info($ready ? 'Admin accounts present.' : 'Preflight passed. Initial accounts required.');

                return self::SUCCESS;
            }
            $secrets = $ready ? [] : $this->initialPasswords();
            $paths = [$package.'/database/migrations', $package.'/database/identity'];
            foreach (['0001_01_01_000000_create_users_table.php' => 'users', '0001_01_01_000001_create_cache_table.php' => 'cache'] as $file => $table) {
                $path = database_path('migrations/'.$file);
                if (! Schema::hasTable($table) && is_file($path)) {
                    $paths[] = $path;
                }
            }
            if ($this->call('migrate', ['--realpath' => true, '--path' => $paths, '--force' => true]) !== 0) {
                throw new RuntimeException('Migrations failed.');
            }
            if (parent::handle() !== self::SUCCESS) {
                return self::FAILURE;
            }
            $config = config_path('laravel-vben-multi-admin.php');
            if (! file_exists($config) && ! is_link($config)) {
                $out = fopen($config, 'xb');
                if (! $out) {
                    throw new RuntimeException('Cannot publish configuration.');
                }
                try {
                    $content = file_get_contents($package.'/config/laravel-vben-multi-admin.php');
                    if (fwrite($out, $content) !== strlen($content)) {
                        throw new RuntimeException('Incomplete configuration file.');
                    }
                } finally {
                    fclose($out);
                }
            }
            if (! $ready) {
                AdminSeeder::seed($subject, $secrets);
            }
            unset($secrets);
            if (! AdminSeeder::initialized($subject)) {
                throw new RuntimeException('Admin identity check failed.');
            }
            if (! $this->option('skip-frontend')) {
                $version = $release->run('install');
                $release->entry();
                $url = url($panel['path'].'/login');
                $this->info('Admin '.$version.' '.$url);
            } else {
                $this->warn('Frontend skipped.');
            }
            $this->info($ready ? 'Existing users and passwords preserved.' : 'Initialized cmsadmin and admin.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e::class === RuntimeException::class ? $e->getMessage() : 'Installation failed ('.$e::class.'). Check the database, configuration and filesystem.');

            return self::FAILURE;
        } finally {
            if (is_resource($lock)) {
                fclose($lock);
            }
        }
    }
}
