<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DictionaryController extends ManagementController
{
    public function index(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/dictionary/read', $this->manage(...));
    }

    public function store(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/dictionary/create', $this->manage(...));
    }

    public function update(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/dictionary/edit', $this->manage(...));
    }
}
