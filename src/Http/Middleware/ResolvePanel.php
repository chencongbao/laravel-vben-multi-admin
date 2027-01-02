<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Middleware;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Auth\SessionController;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelConfiguration;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelContext;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolvePanel
{
    public function __construct(private readonly Registry $registry) {}

    public function handle(Request $request, Closure $next, string $type): Response
    {
        $route = $request->route();
        $panel = $this->registry->all()[$route->defaults['panelId'] ?? ''] ?? null;
        abort_unless($panel && $panel['enabled'] && (string) $panel['user_type'] === $type, 404);
        abort_unless(($panel['domain'] ?? null) === $route->getDomain(), 404);
        $uri = '/'.$route->uri();
        $endpoint = $route->defaults['endpoint'] ?? null;
        if (is_string($endpoint) && str_starts_with($endpoint, 'business/')) {
            abort_unless(in_array(AuthorizeBusiness::class, $route->middleware(), true), 404);
        }
        if ($endpoint === 'login') {
            abort_unless($route->getControllerClass() === ($panel['auth']['controller'] ?? SessionController::class), 404);
        }
        if ($endpoint !== null) {
            abort_unless($uri === $panel['api_prefix'].'/'.$endpoint && PanelConfiguration::allows($panel, $endpoint), 404);
        } else {
            $frontend = $panel['path'].'/{page?}';
            $api = $panel['api_prefix'];
            abort_unless($uri === $frontend || $uri === $api.'/branding' ||
                ($panel['login_captcha'] && in_array($uri, [$api.'/captcha/client', $api.'/captcha/gen', $api.'/captcha/check'], true)), 404);
        }
        $request->attributes->set(PanelContext::class, PanelContext::fromPanel($panel));
        try {
            return $next($request);
        } finally {
            $request->attributes->remove('vma.policy');
            $request->attributes->remove(PanelContext::class);
        }
    }
}
