<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginPolicyHooks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoginController extends PanelController
{
    final public function login(Request $request): JsonResponse
    {
        return $this->run($request, 'login', new LoginPolicyHooks($this->additionalRules(...), $this->allowsLogin(...)));
    }

    protected function additionalRules(): array
    {
        return [];
    }

    protected function allowsLogin(string $account, string $subject, array $fields): bool
    {
        return true;
    }
}
