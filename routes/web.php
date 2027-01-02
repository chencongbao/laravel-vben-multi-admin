<?php

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\FrontendController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Middleware\ResolvePanel;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Support\Facades\Route;

foreach (app(Registry::class)->enabled() as $panel) {
    $group = Route::middleware(ResolvePanel::class.':'.$panel['user_type']);
    if (isset($panel['domain'])) {
        $group->domain($panel['domain']);
    }
    $group->group(static function () use ($panel): void {
        Route::get($panel['path'].'/{page?}', FrontendController::class)
            ->where('page', '[a-z0-9_/-]+')->defaults('panelId', $panel['id'])->name('multi.'.$panel['id'].'.frontend');
    });
}
