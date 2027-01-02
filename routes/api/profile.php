<?php

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile\AccountController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile\ColumnPreferenceController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile\MailboxController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile\NavigationController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile\PersonalDeviceController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile\SecurityController;

return static function (array $panel): array {
    return [
        'me' => ['GET', AccountController::class, 'show'],
        'menus' => ['GET', NavigationController::class, 'menus'],
        'permissions' => ['GET', NavigationController::class, 'permissions'],
        'preferences/columns' => ['GET', ColumnPreferenceController::class, 'show'],
        'preferences/columns/save' => ['POST', ColumnPreferenceController::class, 'update'],
        'manage/mailbox/read' => ['GET', MailboxController::class, 'show'],
        'manage/mailbox/send' => ['POST', MailboxController::class, 'send'],
        'manage/mailbox/verify' => ['POST', MailboxController::class, 'verify'],
        'profile/devices' => ['GET', PersonalDeviceController::class, 'index'],
        'profile/devices/revoke' => ['POST', PersonalDeviceController::class, 'revoke'],
        'security/password' => ['POST', SecurityController::class, 'password'],
        'security/status' => ['GET', SecurityController::class, 'status'],
        'security/start' => ['POST', SecurityController::class, 'start'],
        'security/confirm' => ['POST', SecurityController::class, 'confirm'],
        'security/disable' => ['POST', SecurityController::class, 'disable'],
    ];
};
