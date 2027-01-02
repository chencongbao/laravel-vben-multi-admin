<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NavigationController extends PanelController
{
    public function permissions(Request $request): JsonResponse
    {
        return $this->run($request, 'permissions', $this->readPermissions(...));
    }

    public function menus(Request $request): JsonResponse
    {
        return $this->run($request, 'menus', $this->readMenus(...));
    }

    private function readPermissions(PanelCall $call, array &$event, array &$details): array
    {
        $permissions = $call->access->context->permissions;
        $details['count'] = count($permissions);

        return [200, 'ok', $permissions];
    }

    private function readMenus(PanelCall $call, array &$event, array &$details): array
    {
        $panel = $call->access->panel;
        $canShow = $call->access->canShow;
        $menus = $call->session->factor->limited() ? [] : [['title' => 'menu.dashboard', 'path' => $panel['path'].'/workspace']];
        foreach ($panel['menus'] as $menu) {
            if ($canShow($menu['permission'], $menu['path'])) {
                $menus[] = ['title' => $menu['title'], 'path' => $panel['path'].'/'.$menu['path']];
            }
        }

        $details['count'] = count($menus);

        return [200, 'ok', $menus];
    }
}
