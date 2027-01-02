<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class BrandController
{
    public function __invoke(Request $request, Registry $registry): JsonResponse
    {
        $panel = $registry->get($request->route('panelId'));
        $data = Brand::read($panel, true);
        $response = response()->json($data, 200, ['Cache-Control' => 'private, no-cache', 'X-Content-Type-Options' => 'nosniff']);
        $response->setEtag(hash('sha256', $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
