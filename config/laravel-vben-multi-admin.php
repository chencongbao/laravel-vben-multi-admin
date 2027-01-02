<?php

use Chencongbao\LaravelVbenMultiAdmin\Models\Management\User;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\PanelDirectory;

return [
    'panels' => app_path('Panels'),
    'identity_provider' => PanelDirectory::class,
    'user_model' => User::class,
    'token_minutes' => 120,
];
