<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\LoginPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CaptchaSettingsController extends PanelController
{
    public function show(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/security/read', $this->handle(...));
    }

    public function update(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/security/edit', $this->handle(...));
    }

    public function preview(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/security/preview', $this->handle(...));
    }

    public function check(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/security/check', $this->handle(...));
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

        if (! $call->session->superAdmin || $event['panel'] !== 'admin') {
            return [403, 'missing_permission', null];
        }
        $google = $request->header('X-VMA-Scope') === 'google';
        $target = $google ? $request->header('X-VMA-Target') : $context->panel;
        $panel = $call->registry->get($target);
        if (! $google && ! $panel['login_captcha']) {
            return [403, 'missing_permission', null];
        }

        return [200, 'ok', LoginPolicy::handle($request, $panel, $context, $factor, $call->identity, $endpoint, $event, $details, $google)];
    }
}
