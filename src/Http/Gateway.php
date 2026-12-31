<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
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
        try {
            $result = DB::transaction(function () use ($request, $panel, $endpoint, &$event) {
                [$status,$reason,$data] = $this->dispatch($request, $panel, $endpoint, $event);
                DB::table('vma_events')->insert($event + ['status' => $status, 'reason' => $reason, 'created_at' => now()->utc()]);

                return [$status, $data];
            });
            [$status,$data] = $result;
        } catch (Throwable $exception) {
            $status = 503;
            $data = null;
            try {
                DB::table('vma_events')->insert($event + ['status' => 503, 'reason' => 'execution_failed', 'created_at' => now()->utc()]);
            } catch (Throwable) {
                error_log('Multi-admin audit unavailable '.$trace);
            }
            error_log('Multi-admin request failed '.$trace.' '.$exception::class);
        }

        return response()->json($status === 200 ? $data : ['message' => 'Request denied', 'trace' => $trace], $status)
            ->header('X-Request-Id', $trace)->header('Cache-Control', 'no-store');
    }

    private function dispatch(Request $r, array $p, string $endpoint, array &$event): array
    {
        $id = $p['id'];
        $login = $endpoint === 'login';
        if ($login) {
            $bucket = 'vma:login:'.$id.':'.$r->ip();
            if (RateLimiter::tooManyAttempts($bucket, 10)) {
                return [429, 'throttled', null];
            }
            RateLimiter::hit($bucket, 60);
            $input = $r->all();
            if (array_diff_key($input, ['username' => 1, 'password' => 1]) ||
                Validator::make($input, ['username' => 'required|string|max:128', 'password' => 'required|string|max:512'])->fails()) {
                return [422, 'invalid_form', null];
            }
            $user = $this->identity->authenticate($input['username'], $input['password']);
        } else {
            $bearer = $r->bearerToken();
            if (! $bearer) {
                return [401, 'missing_token', null];
            }
            $token = Sanctum::$personalAccessTokenModel::findToken($bearer);
            $expiry = config('sanctum.expiration');
            if (! $token || ! $token->expires_at?->isFuture() ||
                ($expiry && $token->created_at->lte(now()->subMinutes((int) $expiry)))) {
                return [401, 'invalid_token', null];
            }
            $user = $token->tokenable;
        }
        if (! $user || ! $user instanceof Authenticatable) {
            return [401, 'invalid_account', null];
        }
        $event['account'] = (string) $user->getAuthIdentifier();
        if ((string) $user->user_type !== (string) $p['user_type']) {
            return [401, 'panel_mismatch', null];
        }
        $subject = $this->identity->activeSubject($user);
        if ($subject === null || $subject === '') {
            return [401, 'inactive_subject', null];
        }
        $event['subject'] = $subject;
        $abilities = ['panel:'.$id, 'subject:'.hash('sha256', $subject)];
        if ($login) {
            $ttl = (int) config('laravel-vben-multi-admin.token_minutes');
            if ($ttl < 1) {
                return [503, 'invalid_ttl', null];
            }
            $issued = $user->createToken('multi-admin:'.$id, $abilities, now()->addMinutes($ttl));

            return [200, 'signed_in', ['token' => $issued->plainTextToken]];
        }
        if ($token->abilities !== $abilities || $token->name !== 'multi-admin:'.$id) {
            return [401, 'scope_mismatch', null];
        }
        if ($endpoint === 'logout') {
            $token->delete();

            return [200, 'signed_out', ['ok' => true]];
        }
        $granted = DB::table('vma_roles as r')
            ->join('vma_user_roles as u', 'u.role_id', '=', 'r.id')
            ->join('vma_role_permissions as g', 'g.role_id', '=', 'r.id')
            ->where(['r.panel' => $id, 'r.subject' => $subject, 'r.active' => true, 'u.account' => $event['account']])
            ->get(['r.panel', 'r.subject', 'u.account', 'g.permission'])
            ->filter(fn ($grant) => $grant->panel === $id && $grant->subject === $subject && $grant->account === $event['account'])
            ->pluck('permission')->all();
        $permissions = array_values(array_intersect(array_map(fn ($key) => $id.'.'.$key, array_keys($p['permissions'])), $granted));
        $context = new Context($id, $event['account'], $subject, $permissions);
        if ($endpoint === 'me') {
            return [200, 'ok', ['panel' => $id, 'name' => $p['name'], 'path' => $p['path'], 'account' => $context->account]];
        }
        if ($endpoint === 'permissions') {
            return [200, 'ok', $permissions];
        }
        if ($endpoint === 'menus') {
            $menus = [];
            foreach ($p['menus'] as $menu) {
                if (in_array($id.'.'.$menu['permission'], $permissions, true)) {
                    $menus[] = ['title' => $menu['title'], 'path' => $p['path'].'/'.$menu['path']];
                }
            }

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

            return [200, 'ok', $action->execute($context,$data)];
        }

        return [403, 'unregistered', null];
    }
}
