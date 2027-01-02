<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelLabels;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Operations;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\PlatformConfiguration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AccountController extends PanelController
{
    public function show(Request $request): JsonResponse
    {
        return $this->run($request, 'me', $this->profile(...));
    }

    private function profile(PanelCall $call, array &$event, array &$details): array
    {
        $request = $call->request;
        $context = $call->access->context;
        $panel = $call->access->panel;
        $id = $call->access->context->panel;
        $permissions = $call->access->context->permissions;
        $canShow = $call->access->canShow;
        $superAdmin = $call->session->superAdmin;
        $factor = $call->session->factor;
        $managed = ($panel['management'] ?? false) || ($panel['modules']['settings'] ?? false);
        $labelSources = $sources = [];
        if ($id === 'admin' && ! $factor->limited()) {
            foreach ($panel['log_sources'] ?? [] as $key => $source) {
                if (in_array("admin.audit.$key.operation", $permissions, true) || in_array("admin.audit.$key.login", $permissions, true)) {
                    $sources[] = $source;
                    $labelSources[$key] = $source;
                }
                if (in_array("admin.manage.protection.$key.read", $permissions, true)) {
                    $labelSources[$key] = $source;
                }
            }
        }
        $platform = PlatformConfiguration::available($call);
        if ($platform) {
            $labelSources = $call->registry->all();
        }
        $navigation = [];
        foreach ($panel['catalog']['menus'] as $item) {
            if (! in_array($item['id'], ['_/access/roles', '_/access/permissions', '_/access/menus'], true) && str_starts_with($item['id'], '_/') && $item['active'] && $canShow($item['permission'], $item['id'])) {
                $navigation[] = ['id' => basename($item['id']), 'label' => $item['label'], 'position' => $item['position']];
            }
        }

        return [200, 'ok', ['platform' => $platform, 'super_admin' => $superAdmin, 'navigation' => $id === 'admin' ? $navigation : null, 'labels' => PanelLabels::messages($panel, $labelSources), 'log_sources' => array_map(fn ($source) => ['id' => $source['id']], $sources), 'username' => $request->attributes->get('vma.login'), 'panel' => $id, 'name' => $panel['name'], 'path' => $panel['path'], 'account' => $context->account, 'welcome' => $managed && ! $factor->limited() ? Operations::welcome($context) : null, 'enrollment_required' => $factor->limited()]];
    }
}
