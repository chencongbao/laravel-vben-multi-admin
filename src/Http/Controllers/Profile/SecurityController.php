<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Profile\ProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SecurityController extends PanelController
{
    public function password(Request $request): JsonResponse
    {
        return $this->run($request, 'security/password', $this->handle(...));
    }

    public function status(Request $request): JsonResponse
    {
        return $this->run($request, 'security/status', $this->handle(...));
    }

    public function start(Request $request): JsonResponse
    {
        return $this->run($request, 'security/start', $this->handle(...));
    }

    public function confirm(Request $request): JsonResponse
    {
        return $this->run($request, 'security/confirm', $this->handle(...));
    }

    public function disable(Request $request): JsonResponse
    {
        return $this->run($request, 'security/disable', $this->handle(...));
    }

    private function handle(PanelCall $call, array &$event, array &$details): array
    {
        $request = $call->request;
        $endpoint = $call->endpoint;
        $session = $call->session;
        $id = $call->access->context->panel;
        $factor = $call->session->factor;
        // Mandatory enrollment must remain available even when self-service is disabled.
        $modules = $call->access->panel['modules'];
        if ((! $modules['profile'] || ! $modules['google_auth']) && ! $factor->limited() && in_array($endpoint, ['security/start', 'security/confirm'], true)) {
            return [404, 'unregistered', null];
        }
        if (in_array($endpoint, ['security/start', 'security/confirm'], true)) {
            $factor->requireBindingIp($event['ip']);
        }
        $event['permission'] = $id.'.self.'.$endpoint;

        return [200, 'ok', $factor->handle($endpoint, ProfileRequest::check($request, $endpoint), $session->token, $call->identity, $details)];
    }
}
