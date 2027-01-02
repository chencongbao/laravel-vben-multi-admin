<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Closure;

final readonly class LoginPolicyHooks
{
    public function __construct(public Closure $rules, public Closure $allows) {}
}
