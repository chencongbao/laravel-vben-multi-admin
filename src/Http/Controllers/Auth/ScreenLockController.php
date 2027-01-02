<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ScreenLockController extends PanelController
{
    public function lock(Request $request): JsonResponse
    {
        return $this->run($request, 'security/lock');
    }

    public function unlock(Request $request): JsonResponse
    {
        return $this->run($request, 'security/unlock');
    }
}
