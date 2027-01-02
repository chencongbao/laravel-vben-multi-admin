<?php

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management\DeviceController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management\DictionaryController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management\MenuController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management\PermissionController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management\ReleaseController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management\RoleController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management\SettingController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management\UserController;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;

return static function (array $panel): array {
    $paths = [
        'devices' => ['GET', DeviceController::class, 'index'],
        'devices/revoke' => ['POST', DeviceController::class, 'revoke'],
    ];
    if (($panel['management'] ?? false) === true) {
        if ($panel['id'] === 'admin' && $panel['user_type'] === 1) {
            $paths['manage/panels/read'] = ['GET', ReleaseController::class, 'index'];
            $paths['manage/panels/publish'] = ['POST', ReleaseController::class, 'publish'];
            $paths['manage/panels/rollback'] = ['POST', ReleaseController::class, 'rollback'];
            $paths['manage/roles/logs'] = ['POST', RoleController::class, 'grantLogs'];
        }
        $controllers = [
            'settings' => SettingController::class,
            'dictionary' => DictionaryController::class,
            'users' => UserController::class,
            'roles' => RoleController::class,
            'permissions' => PermissionController::class,
            'menus' => MenuController::class,
        ];
        foreach (Catalog::OPERATIONS as $resource => $ops) {
            foreach ($ops as $op) {
                $paths["manage/$resource/$op"] = [
                    $op === 'read' ? 'GET' : 'POST',
                    $controllers[$resource],
                    match ($op) {
                        'read' => 'index', 'create' => 'store', 'edit' => 'update', default => $op
                    },
                ];
            }
        }
    }

    return $paths;
};
