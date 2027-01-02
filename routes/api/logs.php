<?php

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Logs\AuditLogController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Logs\LoginBlacklistController;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LoginBlacklist;

return static function (array $panel): array {
    $paths = [
        'logs/login' => ['GET', AuditLogController::class, 'login'],
        'logs/operation' => ['GET', AuditLogController::class, 'operation'],
    ];
    if (($panel['management'] ?? false) === true && $panel['id'] === 'admin' && $panel['user_type'] === 1) {
        foreach (LoginBlacklist::PERMISSIONS as $verb) {
            if ($verb !== 'ip') {
                $paths['blacklist/'.$verb] = $verb === 'read' ? ['GET', LoginBlacklistController::class, 'index'] : ['POST', LoginBlacklistController::class, $verb];
            }
        }
    }

    return $paths;
};
