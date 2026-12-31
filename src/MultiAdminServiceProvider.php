<?php

namespace Chencongbao\LaravelVbenMultiAdmin;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Http\Gateway;
use Chencongbao\LaravelVbenMultiAdmin\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Security\PruneSecurity;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use LogicException;

final class MultiAdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // All providers register before any boot method can expose global endpoints.
        $this->app['config']->set('tianai.routes_enabled', false);
        $this->app->register(\Spatie\Activitylog\ActivitylogServiceProvider::class);
        $this->mergeConfigFrom(__DIR__.'/../config/laravel-vben-multi-admin.php', 'laravel-vben-multi-admin');
        $this->app->singleton(Registry::class, fn () => new Registry(config('laravel-vben-multi-admin.panels')));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([Frontend\SyncCatalog::class, PruneSecurity::class, Frontend\Build::class, Frontend\Publish::class, Frontend\Rollback::class, Frontend\Versions::class, Frontend\Install::class, Frontend\MakePanel::class, Frontend\Dev::class]);
        }
        $this->publishes([__DIR__.'/../stubs/Panels/Admin' => config('laravel-vben-multi-admin.panels').'/Admin'], 'multi-admin-install');
        $this->publishes([__DIR__.'/../config/laravel-vben-multi-admin.php' => config_path('laravel-vben-multi-admin.php')], 'multi-admin-config');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'multi-admin');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $provider = config('laravel-vben-multi-admin.identity_provider');
        if ($provider) {
            $this->app->bind(IdentityProvider::class, $provider);
        }
        $panels = $this->app->make(Registry::class)->all();
        if ($panels && ! $this->app->bound(IdentityProvider::class)) {
            if ($this->app->runningInConsole() && str_starts_with($_SERVER['argv'][1] ?? '', 'multi-admin:')) {
                return;
            }
            throw new LogicException('Configure a multi-admin identity provider first.');
        }
        if ($this->app->routesAreCached()) {
            return;
        }
        foreach ($panels as $p) {
            Route::get($p['path'].'/{page?}', Frontend\Entry::class)
                ->where('page', '[a-z0-9_/-]+')->defaults('panelId', $p['id'])->name('multi.'.$p['id'].'.frontend');
            Route::get($p['api_prefix'].'/branding', Management\Brand::class)->defaults('panelId', $p['id'])->name('multi.'.$p['id'].'.branding');
            if (($p['login_captcha'] ?? false) === true) {
                Route::get($p['api_prefix'].'/captcha/client', [Security\LoginCaptcha::class, 'client'])->name('multi.'.$p['id'].'.captcha.client');
                foreach (['gen', 'check'] as $step) {
                    Route::post($p['api_prefix'].'/captcha/'.$step, [Security\LoginCaptcha::class, 'challenge'])->defaults('panelId', $p['id'])->defaults('step', $step)->name('multi.'.$p['id'].'.captcha.'.$step);
                }
            }
            $paths = ['password/request' => 'POST', 'password/reset' => 'POST', 'login' => 'POST', 'logout' => 'POST', 'me' => 'GET', 'menus' => 'GET', 'permissions' => 'GET'];
            $paths += ['preferences/columns' => 'GET', 'preferences/columns/save' => 'POST'];
            $paths += ['security/lock' => 'POST', 'security/unlock' => 'POST', 'manage/mailbox/read' => 'GET', 'manage/mailbox/send' => 'POST', 'manage/mailbox/verify' => 'POST', 'profile/devices' => 'GET', 'profile/devices/revoke' => 'POST', 'security/password' => 'POST', 'security/status' => 'GET', 'security/start' => 'POST', 'security/confirm' => 'POST', 'security/disable' => 'POST',
                'devices' => 'GET', 'devices/revoke' => 'POST', 'logs/login' => 'GET', 'logs/operation' => 'GET'];
            if (($p['management'] ?? false) === true) {
                if ($p['login_captcha'] ?? false) {
                    $paths += ['manage/security/read' => 'GET', 'manage/security/edit' => 'POST', 'manage/security/preview' => 'POST', 'manage/security/check' => 'POST'];
                }
                $paths += ['manage/brand/read' => 'GET', 'manage/brand/edit' => 'POST', 'manage/smtp/read' => 'GET', 'manage/smtp/edit' => 'POST', 'manage/smtp/test' => 'POST'];
                if ($p['id']==='admin' && $p['user_type']===1) {
                    $paths['manage/roles/logs']='POST';
                }
                foreach (Catalog::OPERATIONS as $resource => $ops) {
                    foreach ($ops as $op) {
                        $paths["manage/$resource/$op"] = $op === 'read' ? 'GET' : 'POST';
                    }
                }
            }
            foreach ($p['routes'] as $i => $entry) {
                $paths['actions/'.$entry['path']] = $entry['method'];
            }
            foreach ($paths as $path => $method) {
                Route::match([$method], $p['api_prefix'].'/'.$path, Gateway::class)
                    ->defaults('panelId', $p['id'])->defaults('endpoint', $path)
                    ->name('multi.'.$p['id'].'.'.str_replace('/', '.', $path));
            }
        }
    }
}
