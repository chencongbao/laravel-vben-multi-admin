<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Logs;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LogEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuditLogController extends PanelController
{
    public function login(Request $request): JsonResponse
    {
        return $this->run($request, 'logs/login', $this->handle(...));
    }

    public function operation(Request $request): JsonResponse
    {
        return $this->run($request, 'logs/operation', $this->handle(...));
    }

    private function handle(PanelCall $call, array &$event, array &$details): array
    {
        return app(LogEndpoint::class)->handle($call, $event, $details);
    }
}
