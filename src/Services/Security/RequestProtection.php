<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Security;

use Chencongbao\LaravelVbenMultiAdmin\Http\BrowserSession;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\InputContract;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\CaptchaTrigger;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginCaptcha;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LoginBlacklist;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\LoginPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class RequestProtection
{
    public function check(Request $request, array &$panel, array &$event, array &$details): void
    {
        $panelId = $panel['id'];
        $endpoint = $event['endpoint'];
        $clientIp = $event['ip'];
        $limits = $panel['security']['limits'];
        if ($request->headers->has('X-VMA-Session')) {
            BrowserSession::check($request);
        }
        // Count denied attempts even when the application uses a database cache.
        $login = $endpoint === 'login' || str_starts_with($endpoint, 'password/');
        $bucket = 'vma:'.$panelId.':'.($login ? 'login' : 'api').':'.$clientIp;
        if (! RateLimiter::attempt($bucket, $limits[$login ? 'login' : 'api'], fn () => true, 60)) {
            throw new Denied('rate_limited', 429);
        }
        if (str_starts_with($endpoint, 'security/') && $request->isMethod('post') && ! RateLimiter::attempt('vma:factor:'.$panelId.':'.$clientIp, $limits['factor'], fn () => true, 60)) {
            throw new Denied('rate_limited', 429);
        }
        InputContract::transport($request);
        if ($endpoint === 'login') {
            $event['ip'] = LoginBlacklist::ip($clientIp);
            if (LoginBlacklist::manuallyBlocked($panelId, $event['ip']) || ! $panel['security']['profile']::allowsLoginFrom($panelId, $event['ip'])) {
                throw new Denied('ip_blocked', 403);
            }
        }
        if ($endpoint !== 'login') {
            return;
        }
        $policy = LoginPolicy::read($panel);
        $panel['require_totp'] = $policy['require_totp'];
        if (! $panel['login_captcha']) {
            $policy['enabled'] = false;
        }
        $request->attributes->set('vma.policy', $policy);
        $required = CaptchaTrigger::required($panelId, $event['ip'], $policy);
        if ($panel['login_captcha'] && ! $required && $request->json('otp') !== null && $request->json('captcha_token') === null) {
            throw new Denied('otp_challenge_required', 428);
        }
        if ($required || ($request->json('captcha_token') !== null && ($panel['login_captcha'] || $request->json('otp') !== null))) {
            app(LoginCaptcha::class)->verify($request, $panelId);
            $details['captcha'] = true;
        }
    }

    public function denied(array $event, array $details, string $reason, int $status, Closure $audit): void
    {
        $panelId = $event['panel'];
        $endpoint = $event['endpoint'];
        $principal = $event['account'] ?? $details['target_account'] ?? null;
        if ($principal !== null && in_array($reason, ['invalid_or_used_otp', 'reauth_failed'], true)) {
            RateLimiter::hit('vma:otp:'.$panelId.':'.$principal, 120);
        }
        $audit($status, $reason);
        if ($endpoint === 'login') {
            LoginBlacklist::failed($event, $reason);
        }
    }
}
