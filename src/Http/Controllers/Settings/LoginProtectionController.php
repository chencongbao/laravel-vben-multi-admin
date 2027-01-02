<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\LoginProtectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LoginProtectionController extends PanelController
{
    public function show(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/protection/read', $this->handle(...));
    }

    public function update(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/protection/edit', $this->handle(...));
    }

    private function handle(PanelCall $call, array &$event, array &$details): array
    {
        $request = $call->request;
        $endpoint = $call->endpoint;
        $context = $call->access->context;
        $panel = $call->access->panel;
        if (($call->access->panel['management'] ?? false) !== true) {
            return [403, 'unregistered', null];
        }

        return [200, 'ok', LoginProtectionService::handle($request, $context, $panel, $endpoint, $event, $details)];
    }
}
