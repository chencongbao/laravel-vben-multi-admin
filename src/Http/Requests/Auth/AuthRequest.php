<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\EndpointRequest;

final class AuthRequest extends EndpointRequest
{
    protected const RULES = [
        'password/request' => ['email' => 'required|string|max:254|email:rfc'],
        'password/reset' => ['email' => 'required|string|max:254|email:rfc', 'code' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/D'], 'password' => 'required|string|ascii|min:14|max:64|confirmed', 'password_confirmation' => 'required|string|max:64'],
        'security/lock' => [],
        'security/unlock' => self::RECHECK,
    ];
}
