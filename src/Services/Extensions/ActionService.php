<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Extensions;

use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Extensions\ActionRequest;

final class ActionService
{
    public function execute(PanelCall $call, array &$event, array &$details): array
    {
        $request = $call->request;
        $endpoint = $call->endpoint;
        $context = $call->access->context;
        $panel = $call->access->panel;
        $id = $call->access->context->panel;
        $permissions = $call->access->context->permissions;
        foreach ($panel['routes'] as $route) {
            if ($endpoint !== 'actions/'.$route['path'] || $route['method'] !== $request->method()) {
                continue;
            }
            $event['permission'] = $id.'.'.$route['permission'];
            if (! in_array($event['permission'], $permissions, true)) {
                return [403, 'missing_permission', null];
            }
            $action = app($route['handler']);
            $data = ActionRequest::checked($request, $action->rules());
            if ($data === null) {
                return [422, 'invalid_fields', null];
            }

            if (! $action->allows($context, $data)) {
                return [403, 'policy_denied', null];
            }

            $output = $action->execute($context, $data);
            $details['count'] = count($output);

            return [200, 'ok', $output];
        }

        return [403, 'unregistered', null];
    }
}
