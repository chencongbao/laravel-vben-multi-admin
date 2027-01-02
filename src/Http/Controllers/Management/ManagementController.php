<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AccountDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Manager;

abstract class ManagementController extends PanelController
{
    final protected function manage(PanelCall $call, array &$event, array &$details): array
    {
        $request = $call->request;
        $endpoint = $call->endpoint;
        $access = $call->access;
        $context = $call->access->context;
        $panel = $call->access->panel;
        $superAdmin = $call->session->superAdmin;
        if (($call->access->panel['management'] ?? false) !== true) {
            return [403, 'unregistered', null];
        }
        $manager = new Manager($context, $panel, $call->identity instanceof AccountDirectory ? $call->identity : null, $access->grants, $superAdmin, $details['revision']);

        return [200, 'ok', $manager->run($request, $endpoint, $event, $details)];
    }
}
