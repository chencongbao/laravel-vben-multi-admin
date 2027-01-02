<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Middleware;

use Chencongbao\LaravelVbenMultiAdmin\Http\Gateway;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\InputContract;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelContext;
use Chencongbao\LaravelVbenMultiAdmin\Services\Business\DataScope;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class AuthorizeBusiness
{
    public function __construct(private Gateway $gateway) {}

    public function handle(Request $request, Closure $next): JsonResponse
    {
        $route = $request->route();
        $endpoint = $route->defaults['endpoint'];
        $method = $request->isMethod('HEAD') ? 'GET' : $request->method();

        return ($this->gateway)($request, $route->defaults['panelId'], $endpoint, function (PanelCall $call, array &$event, array &$details) use ($method, $endpoint, $request, $next, $route) {
            $entry = $call->access->panel['business'][$method.' '.$endpoint] ?? null;
            if (! $entry || $route->getActionName() !== implode('@', $entry['controller'])) {
                throw new Denied('unregistered', 404);
            }
            $actor = $call->access->context;
            $event['permission'] = $actor->panel.'.'.$entry['permission'];
            if (! app(PanelContext::class)->can($entry['permission'])) {
                throw new Denied('missing_permission');
            }
            if (array_intersect_key($request->all(), array_flip(['panel', 'panelId', 'panel_id', 'user_type', 'subject', 'account', 'record', 'permission']))) {
                throw new Denied('invalid_form', 422);
            }
            $action = new \ReflectionMethod(...$entry['controller']);
            $hasForm = false;
            foreach ($action->getParameters() as $parameter) {
                $type = $parameter->getType();
                if ($type instanceof \ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class)) {
                    $hasForm = true;
                    break;
                }
            }
            if (! $hasForm || isset($entry['rules'])) {
                InputContract::validated($request, $entry['rules'] ?? []);
            }
            $policy = app($entry['policy']);
            $scope = new DataScope($actor, $policy, $entry['controller'][1], $method === 'POST');
            $record = $route->hasParameter('record') ? $scope->record($route->parameter('record')) : null;
            if ($record) {
                $details['target'] = (string) $record->getKey();
            }
            if (! $record && ! $policy->allows($actor, $entry['controller'][1], null)) {
                throw new Denied('policy_denied');
            }
            $request->headers->set('Accept', 'application/json');
            $resolver = $request->getUserResolver();
            $request->setUserResolver(static fn () => $call->session->token->tokenable);
            $request->attributes->set(DataScope::class, $scope);
            $route->forgetParameter('panelId');
            $route->forgetParameter('endpoint');
            if ($record) {
                $route->setParameter('record', $record);
            }
            try {
                $response = $next($request);
                if (($response->exception ?? null) instanceof Denied) {
                    throw $response->exception;
                }
                $status = $response->getStatusCode();
                if ($status !== 200 || ! $response instanceof JsonResponse) {
                    throw new Denied('business_rejected', in_array($status, [400, 403, 404, 409, 422, 429], true) ? $status : 503);
                }

                return [200, 'ok', $response->getData()];
            } finally {
                $request->setUserResolver($resolver);
                $request->attributes->remove(DataScope::class);
            }
        });
    }
}
