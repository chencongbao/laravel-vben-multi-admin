<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Http\BrowserSession;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Auth\AuthRequest;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\InputContract;
use Chencongbao\LaravelVbenMultiAdmin\Http\VerifiedSession;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Devices;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\Factors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

final class SessionAuthenticator
{
    public function __construct(private IdentityProvider $identity) {}

    public function authenticate(Request $request, array $panel, string $endpoint, array &$event, array &$details): array|VerifiedSession
    {
        $id = $panel['id'];
        if (str_starts_with($endpoint, 'password/')) {
            return Recovery::handle($this->identity, $panel, $endpoint, AuthRequest::check($request, $endpoint), $event, $details);
        }
        $bearer = $request->headers->has('X-VMA-Session') ? BrowserSession::read($request, $panel) : $request->bearerToken();
        if (! $bearer) {
            return [401, 'missing_token', null];
        }
        $token = Sanctum::$personalAccessTokenModel::findToken($bearer);
        $expiry = config('sanctum.expiration');
        if (! $token || ! $token->getAttribute('expires_at')?->isFuture() ||
            ($expiry && $token->getAttribute('created_at')->lte(now()->subMinutes((int) $expiry)))) {
            return [401, ! $token && SessionProtection::replaced($id, $bearer) ? 'session_replaced' : 'invalid_token', null];
        }
        if ($request->isMethod('post')) {
            $token = $token->newQuery()->whereKey($token->getKey())->lockForUpdate()->first();
            if (! $token || ! $token->getAttribute('expires_at')?->isFuture()) {
                return [401, 'revoked_token', null];
            }
        }
        $user = $token->tokenable;
        $subject = AccountGuard::subject($this->identity, $user, $panel, str_starts_with($endpoint, 'security/') && $request->isMethod('post'), $event, $details);
        $scope = Catalog::scope($id, $subject);
        $factor = new Factors($user, $panel, false, $request->isMethod('post'));
        $details['totp'] = $factor->enabled();
        $superAdmin = $event['account'] === '1' && Catalog::isSuperAdmin($panel, $subject, $user);
        $details['super_admin'] = $superAdmin;
        $abilities = ['panel:'.$id, 'subject:'.hash('sha256', $subject)];
        if ($factor->limited()) {
            $abilities[] = 'enroll-only';
        }
        $locked = $token->getAttribute('abilities') === [...$abilities, 'screen-locked'];
        if ((! $locked && $token->getAttribute('abilities') !== $abilities) || $token->getAttribute('name') !== 'multi-admin:'.$id) {
            return [401, 'scope_mismatch', null];
        }
        $device = new Devices($scope, $event['account'], $token);
        if (! $device->check($factor->revision(), $id, $event['ip'], $details)) {
            $event['endpoint'] = 'devices/revoke';

            return [401, 'session_ip_changed', null];
        }
        if (in_array($endpoint, ['me', 'logout', 'menus', 'permissions'], true)) {
            InputContract::validated($request, []);
        }
        if ($endpoint === 'logout') {
            DB::table('vma_devices')->where('id', $details['session'])->delete();
            $token->delete();

            return [200, 'signed_out', ['ok' => true]];
        }
        if ($locked) {
            if ($endpoint === 'me') {
                return [200, 'screen_locked', ['locked' => true, 'panel' => $id, 'path' => $panel['path'], 'username' => $request->attributes->get('vma.login'), 'otp_required' => $factor->enabled()]];
            }
            if ($endpoint !== 'security/unlock') {
                throw new Denied('screen_locked', 423);
            }
            $event['permission'] = $id.'.self.security/unlock';
            $factor->reauthenticate($this->identity, AuthRequest::check($request, $endpoint));
            $token->forceFill(['abilities' => $abilities])->saveOrFail();

            return [200, 'screen_unlocked', ['locked' => false]];
        }
        if ($endpoint === 'security/unlock') {
            throw new Denied('not_locked', 409);
        }
        if ($endpoint === 'security/lock') {
            $event['permission'] = $id.'.self.security/lock';
            AuthRequest::check($request, $endpoint);
            $token->forceFill(['abilities' => [...$abilities, 'screen-locked']])->saveOrFail();

            return [200, 'screen_locked', ['locked' => true, 'otp_required' => $factor->enabled()]];
        }
        if ($factor->limited() && ! in_array($endpoint, ['me', 'security/status', 'security/start', 'security/confirm'], true)) {
            throw new Denied('enrollment_required');
        }

        return new VerifiedSession($scope, $factor, $device, $token, $superAdmin);
    }
}
