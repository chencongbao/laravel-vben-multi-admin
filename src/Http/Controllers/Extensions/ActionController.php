<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Extensions;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Services\Extensions\ActionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ActionController extends PanelController
{
    public function execute(Request $request, ActionService $service): JsonResponse
    {
        return $this->run($request, $request->route('endpoint'), $service->execute(...));
    }
}
