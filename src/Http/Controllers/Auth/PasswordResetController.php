<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PasswordResetController extends PanelController
{
    public function send(Request $request): JsonResponse
    {
        return $this->run($request, 'password/request');
    }

    public function reset(Request $request): JsonResponse
    {
        return $this->run($request, 'password/reset');
    }
}
