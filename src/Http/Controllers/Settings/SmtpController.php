<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\SmtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SmtpController extends PanelController
{
    public function show(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/smtp/read', $this->handle(...));
    }

    public function update(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/smtp/edit', $this->handle(...));
    }

    public function test(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/smtp/test', $this->handle(...));
    }

    private function handle(PanelCall $call, array &$event, array &$details): array
    {
        $request = $call->request;
        $endpoint = $call->endpoint;
        $context = $call->access->context;
        $factor = $call->session->factor;
        if (($call->access->panel['management'] ?? false) !== true) {
            return [403, 'unregistered', null];
        }

        return [200, 'ok', SmtpService::handle($request, $context, $call->identity, $factor, $endpoint, $event, $details)];
    }
}
