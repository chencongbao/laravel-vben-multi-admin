<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http;

use Chencongbao\LaravelVbenMultiAdmin\Messages;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelLabels;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\AccountDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\LoginAuditDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Management\Audit;
use Chencongbao\LaravelVbenMultiAdmin\Management\Brand;
use Chencongbao\LaravelVbenMultiAdmin\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Management\Manager;
use Chencongbao\LaravelVbenMultiAdmin\Management\Operations;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Security\Devices;
use Chencongbao\LaravelVbenMultiAdmin\Security\Factors;
use Chencongbao\LaravelVbenMultiAdmin\Security\Fields;
use Chencongbao\LaravelVbenMultiAdmin\Security\LoginCaptcha;
use Chencongbao\LaravelVbenMultiAdmin\Security\LoginPolicy;
use Chencongbao\LaravelVbenMultiAdmin\Security\Logs;
use Chencongbao\LaravelVbenMultiAdmin\Security\MailCenter;
use Chencongbao\LaravelVbenMultiAdmin\Security\Recovery;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Throwable;

final class Gateway
{
    public function __construct(private Registry $registry, private IdentityProvider $identity) {}

    public function __invoke(Request $request, string $panelId, string $endpoint): JsonResponse
    {
        $panel = $this->registry->get($panelId);
        $trace = (string) Str::uuid();
        $event = ['trace' => $trace, 'panel' => $panelId, 'endpoint' => $endpoint, 'method' => $request->method(), 'ip' => $request->ip()];
        $start = hrtime(true);
        $details = ['device' => hash('sha256', (string) $request->userAgent())];
        $audit = function (int $status, string $reason) use (&$event, &$details, $start) {
            Audit::record($event, $details, $start, $status, $reason);
        };
        $browser = $request->headers->has('X-VMA-Session');
        $cookie = null;
        try {
            if ($browser) {
                BrowserSession::check($request);
            }
            // Count denied attempts even when the application uses a database cache.
            $login = $endpoint === 'login' || str_starts_with($endpoint, 'password/');
            $bucket = 'vma:'.$panelId.':'.($login ? 'login' : 'api').':'.$request->ip();
            if (! RateLimiter::attempt($bucket, $login ? 10 : 240, fn () => true, 60)) {
                throw new Denied('rate_limited', 429);
            }
            if (str_starts_with($endpoint, 'security/') && $request->isMethod('post') && ! RateLimiter::attempt('vma:factor:'.$panelId.':'.$request->ip(), 8, fn () => true, 60)) {
                throw new Denied('rate_limited', 429);
            }
            if ($panel['login_captcha'] ?? false) {
                $policy = LoginPolicy::read($panel);
                $panel['require_totp'] = $policy['require_totp'];
                $request->attributes->set('vma.policy', $policy);
            }
            if ($endpoint === 'login' && isset($policy) && ! $policy['enabled'] && $request->json('otp') !== null && $request->json('captcha_token') === null) {
                throw new Denied('otp_challenge_required', 428);
            }
            if ($endpoint === 'login' && ($panel['login_captcha'] ?? false) === true && ($policy['enabled'] || $request->json('captcha_token') !== null)) {
                app(LoginCaptcha::class)->verify($request, $panelId);
                $details['captcha'] = true;
            }
            [$status,$data] = DB::transaction(function () use ($panel, $request, $endpoint, &$event, &$details, $audit, $browser, &$cookie) {
                // Lock before the first consistent read, so a queued writer sees the latest grants.
                if (str_starts_with($endpoint, 'manage/') && $request->isMethod('post')) {
                    Catalog::lock(hash('sha256', 'write:'.$panel['id']));
                }
                [$status,$reason,$data] = $this->dispatch($request, $panel, $endpoint, $event, $details);
                if ($status !== 200) {
                    throw new Denied($reason, $status);
                }
                if ($browser && $endpoint === 'login' && isset($data['token'])) {
                    $nonce = bin2hex(random_bytes(32));
                    $cookie = BrowserSession::issue($request, $panel, $data['token'], $nonce, $request->json('username'));
                    unset($data['token']);
                    $data['session_key'] = $nonce;
                } elseif ($browser && in_array($endpoint, ['logout', 'security/password', 'security/confirm', 'security/disable'], true)) {
                    $cookie = BrowserSession::cookie($request, $panel);
                }
                $audit(200, $reason);

                return [200, $data];
            });
            if (in_array($endpoint, ['manage/mailbox/send', 'manage/smtp/test'], true) && ($data['delivery'] ?? null) instanceof \Closure) {
                $delivery = $data['delivery'];
                unset($data['delivery']);
                $details['parent_trace'] = $event['trace'];
                $event['trace'] = (string) Str::uuid();
                $event['endpoint'] .= '/delivery';
                try {
                    $delivery();
                } catch (Throwable) {
                    throw new Denied('smtp_failed', 502);
                }
                $audit(200, 'smtp_accepted');
            }
        } catch (Throwable $exception) {
            $status = $exception instanceof Denied ? $exception->getCode() : 503;
            $data = null;
            $reason = $exception instanceof Denied ? $exception->getMessage() : 'execution_failed';
            try {
                $principal = $event['account'] ?? $details['target_account'] ?? null;
                if ($principal !== null && in_array($reason, ['invalid_or_used_otp', 'reauth_failed'], true)) {
                    RateLimiter::hit('vma:otp:'.$panelId.':'.$principal, 120);
                }
                $audit($status, $reason);
            } catch (Throwable) {
                $status = 503;
                error_log('Multi-admin audit unavailable '.$trace);
            }
            if ($status === 503) {
                error_log('Multi-admin request failed '.$trace.' '.$exception::class);
            }
        }

        $response = response()->json($status === 200 ? $data : ['message' => Messages::error($status), 'trace' => $trace], $status)
            ->header('Content-Language',Messages::locale())->header('X-Request-Id', $trace)->header('Cache-Control', 'no-store');
        if ($status === 200 && $cookie) {
            $response->headers->setCookie($cookie);
        }

        return $response;
    }

    private function dispatch(Request $r, array $p, string $endpoint, array &$event, array &$details): array
    {
        $id = $p['id'];
        $login = $endpoint === 'login';
        if (str_starts_with($endpoint, 'password/')) {
            return Recovery::handle($this->identity, $p, $endpoint, Fields::check($r, $endpoint), $event, $details);
        }
        if ($login) {
            $input = $r->all();
            if (! $r->isJson() || $r->query->count() || array_diff_key($input, ['username' => 1, 'password' => 1, 'otp' => 1] + (($p['login_captcha'] ?? false) ? ['captcha_token' => 1] : [])) ||
                Validator::make($input, ['username' => 'required|string|max:128', 'password' => 'required|string|max:512', 'otp' => ['sometimes', 'string', 'regex:/^[0-9]{6}$/D']])->fails()) {
                return [422, 'invalid_form', null];
            }
            $user = $this->identity->authenticate($input['username'], $input['password']);
            if (! $user && $this->identity instanceof LoginAuditDirectory) {
                $target = $this->identity->loginTarget($input['username'], $p['user_type']);
                if ($target && (int) $target->user_type === $p['user_type'] && ($owner = $this->identity->activeSubject($target)) !== null && trim($owner) !== '') {
                    $event['subject'] = $owner;
                    $details['target_account'] = (string) $target->getAuthIdentifier();
                    $event['username'] = $target->username;
                }
            }
        } else {
            $bearer = $r->headers->has('X-VMA-Session') ? BrowserSession::read($r, $p) : $r->bearerToken();
            if (! $bearer) {
                return [401, 'missing_token', null];
            }
            $token = Sanctum::$personalAccessTokenModel::findToken($bearer);
            $expiry = config('sanctum.expiration');
            if (! $token || ! $token->expires_at?->isFuture() ||
                ($expiry && $token->created_at->lte(now()->subMinutes((int) $expiry)))) {
                return [401, 'invalid_token', null];
            }
            if ($r->isMethod('post')) {
                $token = $token->newQuery()->whereKey($token->getKey())->lockForUpdate()->first();
                if (! $token || ! $token->expires_at?->isFuture()) {
                    return [401, 'revoked_token', null];
                }
            }
            $user = $token->tokenable;
        }
        if (! $user instanceof Authenticatable || ! $user->exists || $user->getAuthIdentifier() === null) {
            return [401, 'invalid_account', null];
        }
        $details['user_type'] = (int) $user->user_type;
        $event['account'] = (string) $user->getAuthIdentifier();
        if ((string) $user->user_type !== (string) $p['user_type']) {
            return [401, 'panel_mismatch', null];
        }
        $subject = $this->identity->activeSubject($user);
        if ($subject === null || trim($subject) === '') {
            return [401, 'inactive_subject', null];
        }
        $event['subject'] = $subject;
        $event['username'] = $user->username;
        if (($login || (str_starts_with($endpoint, 'security/') && $r->isMethod('post'))) && RateLimiter::tooManyAttempts('vma:otp:'.$id.':'.$event['account'], 5)) {
            throw new Denied('rate_limited', 429);
        }
        $scope = Catalog::scope($id, $subject);
        $factor = new Factors($user, $p, $login, $r->isMethod('post'));
        $details['totp'] = $factor->enabled();
        $superAdmin = $event['account'] === '1' && Catalog::isSuperAdmin($p, $subject, $user);
        $details['super_admin'] = $superAdmin;
        $abilities = ['panel:'.$id, 'subject:'.hash('sha256', $subject)];
        if ($login) {
            if (($p['login_captcha'] ?? false) && $factor->enabled() && ! isset($input['otp'])) {
                return [200, 'otp_required', ['otp_challenge' => LoginCaptcha::continueWithOtp($r, $id)]];
            }
            $ttl = (int) config('laravel-vben-multi-admin.token_minutes');
            if ($ttl < 1) {
                return [503, 'invalid_ttl', null];
            }
            try {
                $factor->login($input['otp'] ?? null);
            } catch (Denied $e) {
                $details['target_account'] = $event['account'];
                unset($event['account']);
                throw $e;
            }
            if ($factor->limited()) {
                $ttl = min($ttl, 10);
                $abilities[] = 'enroll-only';
            }
            $issued = $user->createToken('multi-admin:'.$id, $abilities, now()->addMinutes($ttl));

            $device = new Devices($scope, $event['account'], $issued->accessToken);
            $details['session'] = $device->register($r, $factor->revision());

            return [200, $factor->limited() ? 'enrollment_only' : 'signed_in', ['token' => $issued->plainTextToken, 'enrollment_required' => $factor->limited()]];
        }
        if ($factor->limited()) {
            $abilities[] = 'enroll-only';
        }
        $locked = $token->abilities === [...$abilities, 'screen-locked'];
        if ((! $locked && $token->abilities !== $abilities) || $token->name !== 'multi-admin:'.$id) {
            return [401, 'scope_mismatch', null];
        }
        $device = new Devices($scope, $event['account'], $token);
        $details['session'] = $device->check($factor->revision());
        if ($endpoint === 'logout') {
            DB::table('vma_devices')->where('id', $details['session'])->delete();
            $token->delete();

            return [200, 'signed_out', ['ok' => true]];
        }
        if ($locked) {
            if ($endpoint === 'me') {
                return [200, 'screen_locked', ['locked' => true, 'panel' => $id, 'path' => $p['path'], 'username' => $r->attributes->get('vma.login'), 'otp_required' => $factor->enabled()]];
            }
            if ($endpoint !== 'security/unlock') {
                throw new Denied('screen_locked', 423);
            }
            $event['permission'] = $id.'.self.security/unlock';
            $factor->reauthenticate($this->identity, Fields::check($r, $endpoint));
            $token->forceFill(['abilities' => $abilities])->saveOrFail();

            return [200, 'screen_unlocked', ['locked' => false]];
        }
        if ($endpoint === 'security/unlock') {
            throw new Denied('not_locked', 409);
        }
        if ($endpoint === 'security/lock') {
            $event['permission'] = $id.'.self.security/lock';
            Fields::check($r, $endpoint);
            $token->forceFill(['abilities' => [...$abilities, 'screen-locked']])->saveOrFail();

            return [200, 'screen_locked', ['locked' => true, 'otp_required' => $factor->enabled()]];
        }
        if ($factor->limited() && ! in_array($endpoint, ['me', 'security/status', 'security/start', 'security/confirm'], true)) {
            throw new Denied('enrollment_required');
        }
        $managed = ($p['management'] ?? false) === true;
        if ($managed) {
            $scope = Catalog::scope($id, $subject);
            if (str_starts_with($endpoint, 'manage/') && $r->isMethod('post')) {
                Catalog::lock($scope);
            }
            $details['revision'] = Catalog::revision($scope);
        }
        $p = Catalog::resolve($p, $scope);
        if ($id !== 'admin' && (isset($this->registry->all()['admin']) || $p['user_type'] !== 1)) {
            foreach (['permissions', 'menus'] as $resource) {
                unset($p['permissions']["manage.$resource.read"], $p['permissions']["manage.$resource.edit"]);
            }
        }
        $registered = array_map(fn ($key) => $id.'.'.$key, array_keys($p['permissions']));
        if ($superAdmin) {
            $details['roles'] = [];
            $granted = array_unique([...$registered, ...array_map(fn ($key) => $id.'.'.$key, $p['delegable'] ?? [])]);
            $permissions = $registered;
        } else {
            $granted = DB::table('vma_roles as r')
                ->join('vma_user_roles as u', 'u.role_id', '=', 'r.id')
                ->join('vma_role_permissions as g', 'g.role_id', '=', 'r.id')
                ->where(['r.panel' => $id, 'r.subject' => $subject, 'r.active' => true, 'u.account' => $event['account']])
                ->get(['r.panel', 'r.subject', 'u.account', 'g.permission', 'r.id', 'r.menu_paths'])
                ->filter(fn ($grant) => $grant->panel === $id && $grant->subject === $subject && $grant->account === $event['account'])
                ->values();
            $restricted = $granted->whereNotNull('menu_paths')->pluck('id')->unique();
            $roleMenus = DB::table('vma_role_menus')->where('panel_id', $id)->whereIn('role_id', $restricted)->get()->groupBy('role_id');
            $menuGrants = $granted->groupBy('permission');
            $details['roles'] = $granted->pluck('id')->unique()->values()->all();
            $granted = $granted->pluck('permission')->unique()->sort()->values()->all();
            $permissions = array_values(array_intersect($registered, $granted));
        }
        $canShow = static function (string $permission, string $path) use ($superAdmin, $id, $permissions, &$menuGrants, &$roleMenus): bool {
            $key = $id.'.'.$permission;
            if (!in_array($key, $permissions, true)) {
                return false;
            }

            return $superAdmin || $menuGrants->get($key)->contains(fn ($role) => $role->menu_paths === null
                || (in_array($path, json_decode($role->menu_paths, true, flags: JSON_THROW_ON_ERROR), true)
                    && $roleMenus->get($role->id, collect())->containsStrict('menu', $path)));
        };
        $context = new Context($id, $event['account'], $subject, $permissions);
        if ($managed && str_starts_with($endpoint, 'manage/security/')) {
            return [200, 'ok', LoginPolicy::handle($r, $this->registry->get($id), $context, $factor, $this->identity, $endpoint, $event, $details)];
        }
        if ($managed && str_starts_with($endpoint, 'manage/brand/')) {
            if ($r->isMethod('post') && RateLimiter::tooManyAttempts('vma:otp:'.$id.':'.$event['account'], 5)) {
                throw new Denied('rate_limited', 429);
            }

            return [200, 'ok', Brand::handle($r, $p, $context, $factor, $this->identity, $endpoint, $event, $details)];
        }
        if (($managed && str_starts_with($endpoint, 'manage/smtp/')) || str_starts_with($endpoint, 'manage/mailbox/')) {
            if (! $managed && $r->isMethod('post')) {
                Catalog::lock($scope);
            }

            return [200, 'ok', MailCenter::handle($r, $context, $this->identity, $factor, $endpoint, $event, $details)];
        }
        if (in_array($endpoint, ['preferences/columns', 'preferences/columns/save'], true)) {
            $event['permission'] = $id.'.self.columns';
            $input = Fields::check($r, $endpoint);

            return [200, 'ok', \Chencongbao\LaravelVbenMultiAdmin\Management\ColumnPreferences::handle($context, $p, $input, $details, $superAdmin)];
        }
        if (isset(Fields::RULES[$endpoint])) {
            $event['permission'] = $id.'.self.'.$endpoint;
            if (str_starts_with($endpoint, 'logs/')) {
                if ($id !== 'admin' || $p['user_type'] !== 1 || !$managed) {
                    throw new Denied('admin_only');
                }
                $input = Fields::check($r, $endpoint);
                $source = $input['source'] ?? 'admin';
                if (!isset($p['log_sources'][$source])) {
                    throw new Denied('unknown_log_source', 422);
                }
                $details['log_source'] = $source;
                $permission = 'admin.audit.'.$source.'.'.substr($endpoint, 5);
                $event['permission'] = $permission;
                if (!in_array($permission, $permissions, true)) {
                    throw new Denied('missing_permission');
                }
                return [200, 'ok', Logs::read($source, $endpoint, $input, $details, $this->identity, $this->registry->get($source)['user_type'], $superAdmin)];
            }
            if (str_starts_with($endpoint, 'profile/devices')) {
                return [200, 'ok', $device->handle(substr($endpoint, 8), Fields::check($r, $endpoint), false, false, $details)];
            }
            if (str_starts_with($endpoint, 'devices')) {
                $all = in_array($id.'.manage.devices.read', $permissions, true);
                $other = $all && in_array($id.'.manage.devices.revoke', $permissions, true);
                if ($all && $endpoint === 'devices') {
                    $event['permission'] = $id.'.manage.devices.read';
                }
                if ($other && $endpoint === 'devices/revoke') {
                    $event['permission'] = $id.'.manage.devices.revoke';
                }

                return [200, 'ok', $device->handle($endpoint, Fields::check($r, $endpoint), $all, $other, $details)];
            }

            return [200, 'ok', $factor->handle($endpoint, Fields::check($r, $endpoint), $token, $this->identity, $details)];
        }
        if ($managed && str_starts_with($endpoint, 'manage/')) {
            $manager = new Manager($context, $p, $this->identity instanceof AccountDirectory ? $this->identity : null, $granted, $superAdmin);

            return [200, 'ok', $manager->run($r, $endpoint, $event, $details)];
        }
        if ($endpoint === 'me') {
            $sources = [];
            if ($id === 'admin' && !$factor->limited()) {
                foreach ($p['log_sources'] ?? [] as $key=>$source) {
                    if (in_array("admin.audit.$key.operation", $permissions, true) || in_array("admin.audit.$key.login", $permissions, true)) {
                        $sources[]=$source;
                    }
                }
            }
            $navigation = [];
            foreach ($p['catalog']['menus'] as $item) {
                if (str_starts_with($item['id'], '_/') && $item['active'] && $canShow($item['permission'], $item['id'])) {
                    $navigation[] = ['id' => basename($item['id']), 'label' => $item['label'], 'position' => $item['position']];
                }
            }
            return [200, 'ok', ['super_admin' => $superAdmin, 'navigation' => $id === 'admin' ? $navigation : null, 'labels' => PanelLabels::messages($p, $sources), 'log_sources' => array_map(fn ($source) => ['id' => $source['id']], $sources), 'username' => $r->attributes->get('vma.login'), 'panel' => $id, 'name' => $p['name'], 'path' => $p['path'], 'account' => $context->account, 'welcome' => $managed && ! $factor->limited() ? Operations::welcome($context) : null, 'enrollment_required' => $factor->limited()]];
        }
        if ($endpoint === 'permissions') {
            $details['count'] = count($permissions);

            return [200, 'ok', $permissions];
        }
        if ($endpoint === 'menus') {
            $menus = [];
            foreach ($p['menus'] as $menu) {
                if ($canShow($menu['permission'], $menu['path'])) {
                    $menus[] = ['title' => $menu['title'], 'path' => $p['path'].'/'.$menu['path']];
                }
            }

            $details['count'] = count($menus);

            return [200, 'ok', $menus];
        }
        foreach ($p['routes'] as $route) {
            if ($endpoint !== 'actions/'.$route['path'] || $route['method'] !== $r->method()) {
                continue;
            }
            $event['permission'] = $id.'.'.$route['permission'];
            if (! in_array($event['permission'], $permissions, true)) {
                return [403, 'missing_permission', null];
            }
            $action = app($route['handler']);
            $rules = $action->rules();
            $input = $r->all();
            $validator = Validator::make($input, $rules);
            if (array_diff_key($input, $rules) || $validator->fails()) {
                return [422, 'invalid_fields', null];
            }
            $data = $validator->validated();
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
