<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Profile\ProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PersonalDeviceController extends PanelController
{
    public function index(Request $request): JsonResponse
    {
        return $this->run($request, 'profile/devices', $this->handle(...));
    }

    public function revoke(Request $request): JsonResponse
    {
        return $this->run($request, 'profile/devices/revoke', $this->handle(...));
    }

    private function handle(PanelCall $call, array &$event, array &$details): array
    {
        $request = $call->request;
        $endpoint = $call->endpoint;
        $session = $call->session;
        $id = $call->access->context->panel;
        $event['permission'] = $id.'.self.'.$endpoint;

        return [200, 'ok', $session->device->handle(substr($endpoint, 8), ProfileRequest::check($request, $endpoint), false, false, $details)];
    }
}
