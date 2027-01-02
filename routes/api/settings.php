<?php

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Settings\BrandSettingsController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Settings\CaptchaSettingsController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Settings\LoginProtectionController;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Settings\SmtpController;

return static function (array $panel): array {
    $paths = [];
    if (($panel['management'] ?? false) === true) {
        if ($panel['id'] === 'admin' || ($panel['login_captcha'] ?? false)) {
            $paths += [
                'manage/security/read' => ['GET', CaptchaSettingsController::class, 'show'],
                'manage/security/edit' => ['POST', CaptchaSettingsController::class, 'update'],
                'manage/security/preview' => ['POST', CaptchaSettingsController::class, 'preview'],
                'manage/security/check' => ['POST', CaptchaSettingsController::class, 'check'],
            ];
        }
        $paths += [
            'manage/brand/read' => ['GET', BrandSettingsController::class, 'show'],
            'manage/brand/edit' => ['POST', BrandSettingsController::class, 'update'],
            'manage/smtp/read' => ['GET', SmtpController::class, 'show'],
            'manage/smtp/edit' => ['POST', SmtpController::class, 'update'],
            'manage/smtp/test' => ['POST', SmtpController::class, 'test'],
        ];
        if ($panel['id'] === 'admin' && $panel['user_type'] === 1) {
            $paths += [
                'manage/protection/read' => ['GET', LoginProtectionController::class, 'show'],
                'manage/protection/edit' => ['POST', LoginProtectionController::class, 'update'],
            ];
        }
    }

    return $paths;
};
