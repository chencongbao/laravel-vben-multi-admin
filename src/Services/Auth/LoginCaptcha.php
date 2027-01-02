<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\Foundation\Contracts\ClientIpResolver;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\CaptchaController;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\LoginPolicy;
use Chencongbao\Tianai\Captcha;
use Illuminate\Cache\Repository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use ReflectionClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LoginCaptcha
{
    private static function root(): string
    {
        return dirname((new ReflectionClass(Captcha::class))->getFileName(), 2);
    }

    public static function clientPath(): string
    {
        return self::root().'/resources/enhanced.js';
    }

    /** @deprecated 兼容旧路由缓存。 */
    public function client(): BinaryFileResponse|JsonResponse
    {
        return app(CaptchaController::class)->client(request());
    }

    private static function scene(string $purpose): string
    {
        return match (true) {
            $purpose === 'login' => 'login',
            str_starts_with($purpose, 'preview:') && strlen($purpose) > 8 => 'preview',
            default => throw new Denied('invalid_fields', 422),
        };
    }

    private static function engine(array $p, array $policy, string $purpose): Captcha
    {
        $config = require self::root().'/config/tianai.php';
        $config['scenes'] = [self::scene($purpose)];
        $config['cache_namespace'] = self::scope($p['id'], $policy, $purpose).':';
        $config['types'] = LoginPolicy::available($p);
        $config['enhanced_font'] = $p['captcha_font'] ?? null;
        $config['ttl'] = $policy['ttl'];
        $config['proof_ttl'] = $policy['proof_ttl'];
        $config['risk'] = [
            'namespace' => self::riskNamespace(self::scope($p['id'], $policy, $purpose)),
            'mode' => $purpose === 'login' && $policy['risk'] ? 'enforce' : 'off',
            'step_up_after' => max(1, intdiv($policy['failures'], 2)),
            'block_after' => $policy['failures'], 'block_seconds' => $policy['minutes'] * 60,
        ] + $config['risk'];

        $store = Cache::store();
        if (! $store instanceof Repository) {
            throw new Denied('cache_error', 503);
        }

        return new Captcha($store, $config);
    }

    private static function scope(string $id, array $policy, string $purpose): string
    {
        return LoginPolicy::scope($id).':'.$purpose.':'.$policy['version'];
    }

    /** Leave space for Tianai's IP and track hashes in Laravel's 255-character cache keys. */
    public static function riskNamespace(string $scope): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $scope, true)), '+/', '-_'), '=').':';
    }

    private static function scoped(Request $request, string $scope): Request
    {
        $copy = clone $request;
        // Tianai reads Request::ip(). Give it the resolved address without a second proxy lookup.
        $copy->server->set('REMOTE_ADDR', app(ClientIpResolver::class)->resolve($request)->ip);
        $copy->headers->remove('Forwarded');
        $copy->headers->remove('X-Forwarded-For');
        $copy->headers->set('User-Agent', hash('sha256', json_encode(['multi-admin-login', $scope, $request->userAgent()], JSON_THROW_ON_ERROR)));

        return $copy;
    }

    public static function run(Request $request, array $p, array $policy, array $body, string $purpose): array
    {
        $scope = self::scope($p['id'], $policy, $purpose);
        $r = self::scoped($request, $scope);
        $engine = self::engine($p, $policy, $purpose);
        $result = null;
        if (! isset($body['id'])) {
            $types = $policy['types'];
            if ($purpose !== 'login') {
                $types = [$body['type']];
            } elseif ($policy['mode'] === 'smart') {
                $strict = Cache::get('tac:risk:'.self::riskNamespace($scope).hash('sha256', (string) $r->ip()), 0) >= intdiv($policy['failures'], 2);
                $hard = ['PUZZLE', 'SLIDER_V2', 'DRAW', 'ORDER', 'MEANING', 'CURVE3'];
                $types = ($strict ? array_intersect($types, $hard) : array_diff($types, $hard)) ?: $types;
            }
            $type = $types[array_rand($types)];
            $result = $engine->generate($type, $r, self::scene($purpose));
            if ($result && ! Cache::put('vma:question:'.$scope.':'.$result['id'], $type, $policy['ttl'])) {
                throw new Denied('cache_error', 503);
            }
        } else {
            $type = Cache::get('vma:question:'.$scope.':'.$body['id']);
            if ($type && ($proof = $engine->check($body['id'], $body['data'], $r))) {
                if ($purpose === 'login') {
                    if (! Cache::put('vma:proof:'.$scope.':'.$proof, $type, $policy['proof_ttl'])) {
                        throw new Denied('cache_error', 503);
                    }
                    $result = ['id' => $proof];
                } elseif ($engine->verify($proof, $r, $type, 'preview')) {
                    $result = ['preview' => true];
                }
            }
        }

        return ['code' => $result ? 200 : 4001, 'data' => $result];
    }

    /** @deprecated 兼容旧路由缓存。 */
    public function challenge(Request $request, string $panelId, string $step): JsonResponse
    {
        return app(CaptchaController::class)->challenge($request, $panelId, $step);
    }

    private static function continuationKey(Request $r, string $panel, string $id): string
    {
        return 'vma:login-otp:'.hash('sha256', json_encode([self::scope($panel, $r->attributes->get('vma.policy'), 'login'), $id, app(ClientIpResolver::class)->resolve($r)->ip, $r->userAgent(), $r->json('username')], JSON_THROW_ON_ERROR));
    }

    public static function continueWithOtp(Request $r, string $panel, int $seconds = 60): string
    {
        $id = bin2hex(random_bytes(32));
        if (! Cache::put(self::continuationKey($r, $panel, $id), true, $seconds)) {
            throw new Denied('otp_unavailable', 503);
        }

        return $id;
    }

    protected function verifyPuzzle(string $proof, Request $r, string $panel): bool
    {
        $policy = $r->attributes->get('vma.policy');
        $scope = self::scope($panel, $policy, 'login');
        $type = Cache::get('vma:proof:'.$scope.':'.$proof);
        $p = app(Registry::class)->get($panel);

        return $type && in_array($type, $policy['types'], true) && self::engine($p, $policy, 'login')->verify($proof, self::scoped($r, $scope), $type, 'login');
    }

    public function verify(Request $r, string $panel): void
    {
        $proof = $r->json('captcha_token');
        if (is_string($proof) && $r->isJson()) {
            if (strlen($proof) === 48 && ! array_key_exists('otp', $r->json()->all()) && $this->verifyPuzzle($proof, $r, $panel)) {
                return;
            }
            if (strlen($proof) === 64 && $r->json('otp')) {
                $key = self::continuationKey($r, $panel, $proof);
                if (Cache::lock($key.':lock', 10)->get(fn () => Cache::get($key) === true && Cache::forget($key))) {
                    return;
                }
            }
        }
        throw new Denied('captcha_required', 428);
    }
}
