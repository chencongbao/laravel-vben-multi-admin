<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SettingController extends ManagementController
{
    public function index(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/settings/read', $this->manage(...));
    }

    public function update(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/settings/edit', $this->manage(...));
    }
}
