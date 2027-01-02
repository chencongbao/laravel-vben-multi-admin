<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RoleController extends ManagementController
{
    public function index(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/roles/read', $this->manage(...));
    }

    public function store(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/roles/create', $this->manage(...));
    }

    public function update(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/roles/edit', $this->manage(...));
    }

    public function grant(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/roles/grant', $this->manage(...));
    }

    public function menus(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/roles/menus', $this->manage(...));
    }

    public function batch(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/roles/batch', $this->manage(...));
    }

    public function grantLogs(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/roles/logs', $this->manage(...));
    }
}
