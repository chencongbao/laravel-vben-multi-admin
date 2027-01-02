<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management\ManagementRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DeviceController extends PanelController
{
    public function index(Request $request): JsonResponse
    {
        return $this->run($request, 'devices', $this->handle(...));
    }

    public function revoke(Request $request): JsonResponse
    {
        return $this->run($request, 'devices/revoke', $this->handle(...));
    }

    private function handle(PanelCall $call, array &$event, array &$details): array
    {
        $request = $call->request;
        $endpoint = $call->endpoint;
        $session = $call->session;
        $id = $call->access->context->panel;
        $permissions = $call->access->context->permissions;
        $event['permission'] = $id.'.self.'.$endpoint;
        $all = in_array($id.'.manage.devices.read', $permissions, true);
        $other = $all && in_array($id.'.manage.devices.revoke', $permissions, true);
        if ($all && $endpoint === 'devices') {
            $event['permission'] = $id.'.manage.devices.read';
        }
        if ($other && $endpoint === 'devices/revoke') {
            $event['permission'] = $id.'.manage.devices.revoke';
        }

        return [200, 'ok', $session->device->handle($endpoint, ManagementRequest::check($request, $endpoint), $all, $other, $details)];
    }
}
