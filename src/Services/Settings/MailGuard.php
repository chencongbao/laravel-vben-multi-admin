<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\Factors;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\MailCenter;
use Illuminate\Support\Facades\RateLimiter;

final class MailGuard
{
    public static function reauthenticate(string $scope, Context $ctx, Factors $factor, IdentityProvider $identity, #[\SensitiveParameter] array $data): void
    {
        if (! RateLimiter::attempt('vma:mail-auth:'.$scope.':'.$ctx->account, 5, fn () => true, 300)) {
            throw new Denied('rate_limited', 429);
        }
        $factor->reauthenticate($identity, $data);
    }

    public static function throttle(string $scope, Context $ctx, string $email): void
    {
        if (! RateLimiter::attempt('vma:mail:'.$scope.':'.$ctx->account, 10, fn () => true, 600) || ! RateLimiter::attempt('vma:recipient:'.MailCenter::lookup($ctx->panel, $email), 1, fn () => true, 60)) {
            throw new Denied('rate_limited', 429);
        }
    }
}
