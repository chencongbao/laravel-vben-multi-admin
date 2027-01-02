<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers;

use Chencongbao\LaravelVbenMultiAdmin\Http\Gateway;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginPolicyHooks;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class PanelController
{
    public function __construct(private readonly Gateway $gateway) {}

    final protected function run(Request $request, string $endpoint, Closure|LoginPolicyHooks|null $handler = null): JsonResponse
    {
        abort_unless($request->route('endpoint') === $endpoint, 404);

        return ($this->gateway)($request, $request->route('panelId'), $endpoint, $handler);
    }
}
