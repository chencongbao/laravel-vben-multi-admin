<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class BrandSettingsController extends PanelController
{
    public function show(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/brand/read', $this->handle(...));
    }

    public function update(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/brand/edit', $this->handle(...));
    }

    private function handle(PanelCall $call, array &$event, array &$details): array
    {
        $request = $call->request;
        $endpoint = $call->endpoint;
        $context = $call->access->context;
        $panel = $call->access->panel;
        $id = $call->access->context->panel;
        $factor = $call->session->factor;
        if (($call->access->panel['management'] ?? false) !== true) {
            return [403, 'unregistered', null];
        }
        if ($request->isMethod('post') && RateLimiter::tooManyAttempts('vma:otp:'.$id.':'.$event['account'], 5)) {
            throw new Denied('rate_limited', 429);
        }

        return [200, 'ok', Brand::handle($request, $panel, $context, $factor, $call->identity, $endpoint, $event, $details)];
    }
}
