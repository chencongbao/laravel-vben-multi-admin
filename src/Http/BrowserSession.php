<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Cookie;

final class BrowserSession
{
    private static function name(array $panel): string
    {
        return 'vma_'.hash('sha256', $panel['id'].'|'.$panel['api_prefix']);
    }

    private static function allowsLocalHttp(Request $request): bool
    {
        if (! app()->environment('local') || ! in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)) {
            return false;
        }

        $url = parse_url((string) config('app.url'));
        $host = strtolower($url['host'] ?? '');

        return ($url['scheme'] ?? '') === 'http'
            && ! isset($url['user']) && ! isset($url['pass'])
            && (in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost'))
            && $host === $request->getHost()
            && ($url['port'] ?? 80) === $request->getPort();
    }

    public static function check(Request $r): void
    {
        if (! $r->isSecure() && ! app()->runningUnitTests() && ! self::allowsLocalHttp($r)) {
            throw new Denied('https_required');
        }
        if ($r->headers->get('Sec-Fetch-Site', 'same-origin') !== 'same-origin' || ($r->headers->has('Origin') && $r->headers->get('Origin') !== $r->getSchemeAndHttpHost()) || $r->headers->has('Authorization')) {
            throw new Denied('invalid_browser_origin');
        }
    }

    public static function issue(Request $r, array $p, #[\SensitiveParameter] string $token, string $nonce, string $login): Cookie
    {
        $payload = Crypt::encryptString(json_encode([self::name($p), $nonce, $token, $login], JSON_THROW_ON_ERROR));

        return self::cookie($r, $p, $payload);
    }

    public static function cookie(Request $r, array $p, ?string $value = null): Cookie
    {
        return Cookie::create(self::name($p), $value, $value === null ? 1 : 0, $p['api_prefix'].'/', null, $r->isSecure(), true, false, Cookie::SAMESITE_STRICT);
    }

    public static function read(Request $r, array $p): string
    {
        $name = self::name($p);
        try {
            $data = json_decode(Crypt::decryptString((string) $r->cookie($name, '')), true, 5, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw new Denied('invalid_browser_session', 401);
        }
        if (($data[0] ?? null) !== $name || ! hash_equals($data[1], (string) $r->header('X-VMA-Session'))) {
            throw new Denied('invalid_browser_session', 401);
        }
        $r->attributes->set('vma.login', $data[3]);

        return $data[2];
    }
}
