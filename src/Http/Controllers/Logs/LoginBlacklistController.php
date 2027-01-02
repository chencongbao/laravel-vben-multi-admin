<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Logs;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LogEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LoginBlacklistController extends PanelController
{
    public function index(Request $request): JsonResponse
    {
        return $this->run($request, 'blacklist/read', $this->handle(...));
    }

    public function block(Request $request): JsonResponse
    {
        return $this->run($request, 'blacklist/block', $this->handle(...));
    }

    public function release(Request $request): JsonResponse
    {
        return $this->run($request, 'blacklist/release', $this->handle(...));
    }

    public function batch(Request $request): JsonResponse
    {
        return $this->run($request, 'blacklist/batch', $this->handle(...));
    }

    private function handle(PanelCall $call, array &$event, array &$details): array
    {
        return app(LogEndpoint::class)->handle($call, $event, $details);
    }
}
