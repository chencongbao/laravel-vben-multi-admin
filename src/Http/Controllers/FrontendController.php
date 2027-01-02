<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers;

use Chencongbao\LaravelVbenMultiAdmin\Frontend\Releases;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

final class FrontendController
{
    public function __invoke(Request $request, Registry $registry): Response
    {
        $panel = $registry->get($request->route('panelId'));
        // Do not serve the SPA shell for the retired Admin operations page.
        abort_if($panel['id'] === 'admin' && $request->route('page') === '_/panels', 404);
        try {
            [$version,$html] = (new Releases($panel))->entry();
        } catch (Throwable) {
            return response('Frontend release unavailable', 503, ['Cache-Control' => 'no-store']);
        }
        $public = array_intersect_key($panel, array_flip(['id', 'name', 'path', 'api_prefix', 'color', 'brand', 'logo', 'login_captcha', 'locales', 'default_locale', 'modules']));
        $value = htmlspecialchars(json_encode($public, JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8');
        $html = str_replace('<head>', '<head><meta name="panel" content="'.$value.'">', $html);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store',
            'X-Multi-Admin-Version' => $version,
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; connect-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; object-src 'none'; frame-ancestors 'none'; base-uri 'none'",
            'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
