<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Profile\ProfileRequest;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\ColumnPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ColumnPreferenceController extends PanelController
{
    public function show(Request $request): JsonResponse
    {
        return $this->run($request, 'preferences/columns', $this->handle(...));
    }

    public function update(Request $request): JsonResponse
    {
        return $this->run($request, 'preferences/columns/save', $this->handle(...));
    }

    private function handle(PanelCall $call, array &$event, array &$details): array
    {
        $request = $call->request;
        $endpoint = $call->endpoint;
        $context = $call->access->context;
        $panel = $call->access->panel;
        $id = $call->access->context->panel;
        $superAdmin = $call->session->superAdmin;
        $event['permission'] = $id.'.self.columns';
        $input = ProfileRequest::check($request, $endpoint);

        return [200, 'ok', ColumnPreferences::handle($context, $panel, $input, $details, $superAdmin)];
    }
}
