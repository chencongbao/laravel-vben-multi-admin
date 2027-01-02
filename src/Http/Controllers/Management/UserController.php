<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UserController extends ManagementController
{
    public function index(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/users/read', $this->manage(...));
    }

    public function store(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/users/create', $this->manage(...));
    }

    public function update(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/users/edit', $this->manage(...));
    }

    public function assign(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/users/assign', $this->manage(...));
    }

    public function batch(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/users/batch', $this->manage(...));
    }
}
