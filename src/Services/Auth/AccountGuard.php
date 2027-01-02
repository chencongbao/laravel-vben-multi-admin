<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\RateLimiter;

final class AccountGuard
{
    public static function subject(IdentityProvider $identity, ?Model $user, array $panel, bool $throttle, array &$event, array &$details): string
    {
        $id = $panel['id'];
        if (! $user instanceof Authenticatable || ! $user->exists || $user->getAuthIdentifier() === null) {
            throw new Denied('invalid_account', 401);
        }
        $details['user_type'] = (int) $user->getAttribute('user_type');
        $event['account'] = (string) $user->getAuthIdentifier();
        if ((string) $user->getAttribute('user_type') !== (string) $panel['user_type']) {
            throw new Denied('panel_mismatch', 401);
        }
        $subject = $identity->activeSubject($user);
        if ($subject === null || trim($subject) === '') {
            throw new Denied('inactive_subject', 401);
        }
        $event['subject'] = $subject;
        $event['username'] = $user->getAttribute('username');
        if ($throttle && RateLimiter::tooManyAttempts('vma:otp:'.$id.':'.$event['account'], 5)) {
            throw new Denied('rate_limited', 429);
        }

        return $subject;
    }
}
