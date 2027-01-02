<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SessionController extends LoginController
{
    public function logout(Request $request): JsonResponse
    {
        return $this->run($request, 'logout');
    }
}
