<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\LoginAuditDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\PanelIdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\PanelUserDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Auth\LoginRequest;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LoginBlacklist;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Devices;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\Factors;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;

final readonly class LoginPipeline
{
    public function __construct(private IdentityProvider $identity, private LoginPolicyHooks $hooks) {}

    public function run(Request $request, array $panel, array &$event, array &$details): array
    {
        return app(Pipeline::class)->send(new LoginAttempt($request, $panel, $event, $details))
            ->through([$this->validateForm(...), $this->checkBlock(...), $this->credentials(...), $this->access(...), $this->secondFactor(...)])
            ->then($this->issue(...));
    }

    private function validateForm(LoginAttempt $attempt, Closure $next): array
    {
        $panel = $attempt->panel;
        $request = $attempt->request;
        $input = $attempt->request->all();
        $rules = ($this->hooks->rules)();
        if (! LoginRequest::isValidLogin($request, (bool) ($panel['login_captcha'] ?? false), $rules)) {
            return [422, 'invalid_form', null];
        }
        $attempt->fields = array_intersect_key($input, $rules);

        return $next($attempt);
    }

    private function checkBlock(LoginAttempt $attempt, Closure $next): array
    {
        $panel = $attempt->panel;
        $id = $attempt->panel['id'];
        $event = &$attempt->event;
        $input = $attempt->request->all();
        $attempt->blocked = LoginBlacklist::blocked($id, $event['ip']);
        if ($attempt->blocked) {
            if (! $this->identity instanceof PanelIdentityProvider || ! $this->identity instanceof LoginAuditDirectory) {
                return [403, 'ip_blocked', null];
            }
            $attempt->candidate = $this->identity->loginTarget($input['username'], $panel['user_type']);
            if (! $attempt->candidate || (int) $attempt->candidate->getAttribute('user_type') !== $panel['user_type']
                || trim((string) $this->identity->activeSubject($attempt->candidate)) === ''
                || ! LoginBlacklist::exempt($id, $event['ip'], $attempt->candidate->getAttribute('login_white_ip'))
                || LoginBlacklist::manuallyBlocked($id, $event['ip'])) {
                return [403, 'ip_blocked', null];
            }
        }

        return $next($attempt);
    }

    private function credentials(LoginAttempt $attempt, Closure $next): array
    {
        $panel = $attempt->panel;
        $id = $attempt->panel['id'];
        $event = &$attempt->event;
        $details = &$attempt->details;
        $input = $attempt->request->all();
        $blocked = $attempt->blocked;
        $user = $this->identity->authenticate($input['username'], $input['password']);
        if (! $user && $this->identity instanceof LoginAuditDirectory) {
            $target = $this->identity->loginTarget($input['username'], $panel['user_type']);
            if ($target instanceof Authenticatable && (int) $target->getAttribute('user_type') === $panel['user_type'] && ($owner = $this->identity->activeSubject($target)) !== null && trim($owner) !== '') {
                $event['subject'] = $owner;
                $details['target_account'] = (string) $target->getAuthIdentifier();
                $event['username'] = $target->getAttribute('username');
                if ($this->identity instanceof PanelIdentityProvider) {
                    $event['auto_block_exempt'] = LoginBlacklist::exempt($id, $event['ip'], $target->getAttribute('login_white_ip'));
                }
            }
        }
        if ($blocked && ! $user) {
            // Keep the same public response as other blocked accounts.
            return [403, 'ip_blocked', null];
        }
        $attempt->subject = AccountGuard::subject($this->identity, $user, $panel, true, $event, $details);
        $attempt->user = $user;

        return $next($attempt);
    }

    private function access(LoginAttempt $attempt, Closure $next): array
    {
        $id = $attempt->panel['id'];
        $event = &$attempt->event;
        $user = $attempt->user;
        $subject = $attempt->subject;
        $candidate = $attempt->candidate;
        $blocked = $attempt->blocked;
        $event['auto_block_exempt'] = LoginBlacklist::exempt($id, $event['ip'], $user->getAttribute('login_white_ip'));
        if ($blocked && (! $event['auto_block_exempt'] || ! $candidate?->is($user))) {
            return [403, 'ip_blocked', null];
        }
        if (($user->getRawOriginal('login_white_ip') !== null && ! is_array($user->getAttribute('login_white_ip'))) ||
            ! LoginAllowlist::allows($user->getAttribute('login_white_ip'), $event['ip'])) {
            return [401, 'login_ip_denied', null];
        }
        if (! ($this->hooks->allows)($event['account'], $subject, $attempt->fields)) {
            throw new Denied('policy_denied', 403);
        }

        return $next($attempt);
    }

    private function secondFactor(LoginAttempt $attempt, Closure $next): array
    {
        $panel = $attempt->panel;
        $id = $attempt->panel['id'];
        $event = &$attempt->event;
        $details = &$attempt->details;
        $request = $attempt->request;
        $input = $attempt->request->all();
        $user = $attempt->user;
        $subject = $attempt->subject;
        $factor = new Factors($user, $panel, true, $request->isMethod('post'));
        $details['totp'] = $factor->enabled();
        $superAdmin = $event['account'] === '1' && Catalog::isSuperAdmin($panel, $subject, $user);
        $details['super_admin'] = $superAdmin;
        $abilities = ['panel:'.$id, 'subject:'.hash('sha256', $subject)];
        if ($factor->limited()) {
            $factor->requireBindingIp($event['ip']);
            if (! isset($input['otp'])) {
                return [200, 'otp_required', $factor->beginLogin(LoginCaptcha::continueWithOtp($request, $id, 300))];
            }
        }
        if (($panel['login_captcha'] || $request->headers->has('X-VMA-Session')) && $factor->enabled() && ! isset($input['otp'])) {
            return [200, 'otp_required', ['otp_challenge' => LoginCaptcha::continueWithOtp($request, $id)]];
        }
        $ttl = (int) config('laravel-vben-multi-admin.token_minutes');
        if ($ttl < 1) {
            return [503, 'invalid_ttl', null];
        }
        try {
            if ($factor->limited()) {
                $factor->confirmLogin($input['captcha_token'] ?? '', $input['otp'], $details);
                $factor = new Factors($user, $panel, false, true);
                $details['totp'] = true;
            } else {
                $factor->login($input['otp'] ?? null);
            }
        } catch (Denied $e) {
            $details['target_account'] = $event['account'];
            unset($event['account']);
            throw $e;
        }
        if ($factor->limited()) {
            throw new Denied('factor_required');
        }
        $attempt->factor = $factor;
        $attempt->ttl = $ttl;
        $attempt->abilities = $abilities;

        return $next($attempt);
    }

    private function issue(LoginAttempt $attempt): array
    {
        $id = $attempt->panel['id'];
        $event = &$attempt->event;
        $details = &$attempt->details;
        $request = $attempt->request;
        $user = $attempt->user;
        $subject = $attempt->subject;
        $scope = Catalog::scope($id, $subject);
        $factor = $attempt->factor;
        $ttl = $attempt->ttl;
        $abilities = $attempt->abilities;
        if ($this->identity instanceof PanelUserDirectory) {
            $this->identity->recordLogin($user, $event['ip']);
        }
        if (! method_exists($user, 'createToken')) {
            throw new Denied('invalid_account', 401);
        }
        $issued = $user->createToken('multi-admin:'.$id, $abilities, now()->addMinutes($ttl));

        SessionProtection::replaceOthers($user, $issued->accessToken, $scope, $event, $details);
        $device = new Devices($scope, $event['account'], $issued->accessToken);
        $details['session'] = $device->register($request, $factor->revision());

        return [200, 'signed_in', ['token' => $issued->plainTextToken, 'enrollment_required' => $factor->limited()]];

    }
}
