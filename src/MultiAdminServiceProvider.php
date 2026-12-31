<?php

namespace Chencongbao\LaravelVbenMultiAdmin;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Http\Gateway;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use LogicException;

final class MultiAdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/laravel-vben-multi-admin.php', 'laravel-vben-multi-admin');
        $this->app->singleton(Registry::class, fn () => new Registry(config('laravel-vben-multi-admin.panels')));
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/laravel-vben-multi-admin.php' => config_path('laravel-vben-multi-admin.php')], 'multi-admin-config');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $provider = config('laravel-vben-multi-admin.identity_provider');
        if ($provider) {
            $this->app->bind(IdentityProvider::class, $provider);
        }
        $panels = $this->app->make(Registry::class)->all();
        if ($panels && ! $this->app->bound(IdentityProvider::class)) {
            throw new LogicException('Configure a multi-admin identity provider first.');
        }
        if ($this->app->routesAreCached()) {
            return;
        }
        foreach ($panels as $p) {
            $paths = ['login' => 'POST', 'logout' => 'POST', 'me' => 'GET', 'menus' => 'GET', 'permissions' => 'GET'];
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
