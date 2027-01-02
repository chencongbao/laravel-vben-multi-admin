<?php

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\BrandController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\CaptchaController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Middleware\ResolvePanel;
use Chencongbao\LaravelVbenMultiAdmin\Panel\BusinessRoutes;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelConfiguration;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Support\Facades\Route;

$modules = [
    require __DIR__.'/api/auth.php',
    require __DIR__.'/api/profile.php',
    require __DIR__.'/api/management.php',
    require __DIR__.'/api/settings.php',
    require __DIR__.'/api/logs.php',
    require __DIR__.'/api/extensions.php',
];
foreach (app(Registry::class)->enabled() as $panel) {
    $group = Route::middleware(ResolvePanel::class.':'.$panel['user_type']);
    if (isset($panel['domain'])) {
        $group->domain($panel['domain']);
    }
    $group->group(static function () use ($panel, $modules): void {
        Route::get($panel['api_prefix'].'/branding', BrandController::class)->defaults('panelId', $panel['id'])->name('multi.'.$panel['id'].'.branding');
        if (($panel['login_captcha'] ?? false) === true) {
            Route::get($panel['api_prefix'].'/captcha/client', [CaptchaController::class, 'client'])->defaults('panelId', $panel['id'])->name('multi.'.$panel['id'].'.captcha.client');
            foreach (['gen', 'check'] as $step) {
                Route::post($panel['api_prefix'].'/captcha/'.$step, [CaptchaController::class, 'challenge'])->defaults('panelId', $panel['id'])->defaults('step', $step)->name('multi.'.$panel['id'].'.captcha.'.$step);
            }
        }
        BusinessRoutes::register($panel);
        $paths = [];
        foreach ($modules as $module) {
            $definitions = $module($panel);
            if (array_intersect_key($paths, $definitions)) {
                throw new LogicException('Duplicate panel endpoint');
            }
            $paths += $definitions;
        }
        foreach ($paths as $path => [$method, $controller, $action]) {
            if (! PanelConfiguration::allows($panel, $path)) {
                continue;
            }
            Route::match([$method], $panel['api_prefix'].'/'.$path, [$controller, $action])
                ->defaults('panelId', $panel['id'])->defaults('endpoint', $path)
                ->name('multi.'.$panel['id'].'.'.str_replace('/', '.', $path));
        }
    });
}
