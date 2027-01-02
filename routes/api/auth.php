<?php

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Auth\PasswordResetController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Auth\ScreenLockController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Auth\SessionController;

return static function (array $panel): array {
    return [
        'password/request' => ['POST', PasswordResetController::class, 'send'],
        'password/reset' => ['POST', PasswordResetController::class, 'reset'],
        'login' => ['POST', $panel['auth']['controller'] ?? SessionController::class, 'login'],
        'logout' => ['POST', SessionController::class, 'logout'],
        'security/lock' => ['POST', ScreenLockController::class, 'lock'],
        'security/unlock' => ['POST', ScreenLockController::class, 'unlock'],
    ];
};
