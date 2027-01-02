<?php

namespace Chencongbao\LaravelVbenMultiAdmin;

use Chencongbao\Foundation\Contracts\ClientIpResolver;
use Chencongbao\Foundation\FoundationServiceProvider;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\InputContract;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Security\PruneSecurity;
use Illuminate\Contracts\Validation\ValidatesWhenResolved;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\ServiceProvider;
use LogicException;
use Spatie\Activitylog\ActivitylogServiceProvider;

final class MultiAdminServiceProvider extends ServiceProvider
{
    private const LEGACY_USER = __NAMESPACE__.'\\Models\\User';

    private const LEGACY_DIRECTORY = __NAMESPACE__.'\\Services\\PanelDirectory';

    public function register(): void
    {
        // All providers register before any boot method can expose global endpoints.
        $this->app['config']->set('tianai.routes_enabled', false);
        if (! $this->app->bound(ClientIpResolver::class)) {
            $this->app->register(FoundationServiceProvider::class);
        }
        $this->app->register(ActivitylogServiceProvider::class);
        $this->mergeConfigFrom(__DIR__.'/../config/laravel-vben-multi-admin.php', 'laravel-vben-multi-admin');
        $config = $this->app['config'];
        foreach (['identity_provider' => self::LEGACY_DIRECTORY, 'user_model' => self::LEGACY_USER] as $key => $legacy) {
            if ($config->get('laravel-vben-multi-admin.'.$key) === $legacy) {
                $config->set('laravel-vben-multi-admin.'.$key, $key === 'user_model' ? Models\Management\User::class : Services\Auth\PanelDirectory::class);
            }
        }
        $this->app->bind(Panel\PanelContext::class, static fn ($app) => $app['request']->attributes->get(Panel\PanelContext::class)
            ?? throw new LogicException('Outside panel request'));
        $this->app->bind(Services\Business\DataScope::class, static fn ($app) => $app['request']->attributes->get(Services\Business\DataScope::class) ?? throw new LogicException('Outside authorized business request'));
        $this->app->singleton(Panel\Locales::class);
        $this->app->singleton(Registry::class, fn () => new Registry(config('laravel-vben-multi-admin.panels')));
    }

    public function boot(): void
    {
        // Laravel has authorized and validated the native FormRequest at this point.
        $this->app->booted(function (): void {
            $this->app->afterResolving(ValidatesWhenResolved::class, static function ($form): void {
                if ($form instanceof FormRequest && $form->attributes->has(Services\Business\DataScope::class)) {
                    InputContract::checkShape($form->all(), $form->validated());
                }
            });
        });
        // Keep existing Sanctum tokens and second-factor identity hashes valid.
        $legacy = self::LEGACY_USER;
        if (! Relation::getMorphedModel($legacy) && ! in_array(Models\Management\User::class, Relation::morphMap(), true)) {
            Relation::morphMap([$legacy => Models\Management\User::class]);
        }
        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\Commands\FrontendInit::class,
                Console\Commands\MakeClass::class,
                Console\Commands\MakeModule::class,
                Console\Commands\InspectPanels::class,
                Console\Commands\PanelInfo::class,
                Console\Commands\Doctor::class,
                Console\Commands\EnablePanel::class,
                Console\Commands\DisablePanel::class,
                Security\ReleaseLoginIp::class,
                Frontend\SyncCatalog::class,
                PruneSecurity::class,
                Frontend\Build::class,
                Frontend\Publish::class,
                Frontend\Rollback::class,
                Frontend\Versions::class,
                Frontend\Install::class,
                Frontend\MakePanel::class,
                Frontend\Dev::class,
            ]);
        }
        $this->publishes([__DIR__.'/../stubs/Panels/Admin' => config('laravel-vben-multi-admin.panels').'/Admin'], 'multi-admin-install');
        $this->publishes([__DIR__.'/../config/laravel-vben-multi-admin.php' => config_path('laravel-vben-multi-admin.php')], 'multi-admin-config');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'multi-admin');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $provider = config('laravel-vben-multi-admin.identity_provider');
        $registry = $this->app->make(Registry::class);
        $adminProvider = $registry->all()['admin']['auth']['provider'] ?? $provider;
        if ($adminProvider === Services\Auth\PanelDirectory::class && is_file(config('laravel-vben-multi-admin.panels').'/Admin/panel.php')) {
            $this->loadMigrationsFrom(__DIR__.'/../database/identity');
        }
        if ($provider) {
            $this->app->bind(IdentityProvider::class, $provider);
        }
        $panels = $registry->enabled();
        if (array_filter($panels, static fn (array $panel): bool => ! isset($panel['auth']['provider'])) && ! $this->app->bound(IdentityProvider::class)) {
            if ($this->app->runningInConsole() && str_starts_with($_SERVER['argv'][1] ?? '', 'multi-admin:')) {
                return;
            }
            throw new LogicException('Configure a multi-admin identity provider first.');
        }
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
    }
}
