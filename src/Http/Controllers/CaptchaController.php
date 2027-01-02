<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers;

use Chencongbao\Foundation\Contracts\ClientIpResolver;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginCaptcha;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\LoginPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class CaptchaController
{
    public function __construct(private readonly Registry $registry, private readonly ClientIpResolver $resolver) {}

    public function client(): BinaryFileResponse
    {
        return response()->file(LoginCaptcha::clientPath(), ['Content-Type' => 'application/javascript', 'Cache-Control' => 'no-cache', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function challenge(Request $request, string $panelId, string $step): JsonResponse
    {
        $panel = $this->registry->get($panelId);
        if (! RateLimiter::attempt('vma:captcha:'.LoginPolicy::scope($panelId).':'.$this->resolver->resolve($request)->ip, $panel['security']['limits']['captcha'], fn () => true, 60)) {
            return response()->json(['code' => 429], 429);
        }
        if (! $request->isJson() || strlen($request->getContent()) > 131072 || $request->query->count()) {
            return response()->json(['code' => 4001], 422);
        }
        $body = $request->json()->all();
        if ($step === 'gen' ? $body !== [] : count($body) !== 2 || ! is_string($body['id'] ?? null) || ! preg_match('/^[a-f0-9]{48}$/D', $body['id']) || ! is_array($body['data'] ?? null)) {
            return response()->json(['code' => 4001], 422);
        }
        $policy = LoginPolicy::read($panel);

        return response()->json($policy['enabled'] ? LoginCaptcha::run($request, $panel, $policy, $body, 'login') : ['code' => 204], 200, ['Cache-Control' => 'no-store']);
    }
}
