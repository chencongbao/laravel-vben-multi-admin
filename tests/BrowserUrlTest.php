<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\Http\BrowserSession;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Illuminate\Http\Request;
use Orchestra\Testbench\TestCase;

final class BrowserUrlTest extends TestCase
{
    public function test_http_is_limited_to_configured_local_origin_and_loopback(): void
    {
        $this->app['env'] = 'local';
        $origin = 'http://demo.localhost';
        config(['app.url' => $origin]);
        $check = static function ($url, $ip = '127.0.0.1', $from = null) {
            try {
                BrowserSession::check(Request::create($url, 'GET', [], [], [], ['REMOTE_ADDR' => $ip, 'HTTP_ORIGIN' => $from ?? $url]));

                return 'ok';
            } catch (Denied $e) {
                return $e->getMessage();
            }
        };
        self::assertSame('ok', $check($origin));
        self::assertSame('invalid_browser_origin', $check($origin, '::1', 'https://example.org'));
        self::assertSame('https_required', $check($origin, '192.0.2.1'));
        self::assertSame('https_required', $check($origin.':8080'));
        self::assertSame('https_required', $check('http://other.localhost'));
        foreach (['http://127.0.0.1:8513', 'http://[::1]', 'http://localhost'] as $url) {
            config(['app.url' => $url]);
            self::assertSame('ok', $check($url));
        }
        config(['app.url' => 'http://example.org']);
        self::assertSame('https_required', $check('http://example.org'));
        config(['app.url' => 'https://demo.localhost']);
        self::assertSame('https_required', $check($origin));
        config(['app.url' => $origin]);
        $this->app['env'] = 'production';
        self::assertSame('https_required', $check($origin));
        self::assertSame('ok', $check('https://demo.localhost'));
    }
}
