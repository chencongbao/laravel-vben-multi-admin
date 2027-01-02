<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Profile;

use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\EndpointRequest;

final class ProfileRequest extends EndpointRequest
{
    protected const RULES = [
        'manage/mailbox/read' => [],
        'manage/mailbox/send' => self::MAIL_WRITE + self::EMAIL + ['id' => 'sometimes|integer:strict|min:1'],
        'manage/mailbox/verify' => self::MAIL_WRITE + self::RECHECK + self::EMAIL + ['code' => ['required', 'string', 'regex:/^[0-9]{8}$/D']],
        'security/password' => self::REAUTH + ['revision' => 'required|integer:strict|min:1', 'otp' => ['sometimes', 'string', 'regex:/^[0-9]{6}$/D'], 'new_password' => ['required', 'string', 'regex:/^[\x21-\x7e]{14,64}$/D', 'different:password', 'confirmed'], 'new_password_confirmation' => 'required|string|max:64'],
        'profile/devices' => self::PAGE + ['id' => 'sometimes|required|uuid'],
        'profile/devices/revoke' => ['id' => 'required|uuid', 'reason' => 'required|string|in:lost,unused,unknown'],
        'security/status' => [],
        'security/start' => self::REAUTH + ['revision' => 'required|integer:strict|min:1'],
        'security/confirm' => ['challenge' => 'required|uuid', 'otp' => self::OTP],
        'security/disable' => self::REAUTH + ['otp' => self::OTP, 'revision' => 'required|integer:strict|min:1'],
        'preferences/columns' => ['page_key' => 'required|string|max:128'],
        'preferences/columns/save' => [
            'page_key' => 'required|string|max:128',
            'revision' => 'required|integer:strict|min:0|max:2147483647',
            'columns' => 'present|array|list|max:80',
            'columns.*' => 'array:field,visible,width',
            'columns.*.field' => ['required', 'string', 'distinct:strict', 'regex:/^[A-Za-z][A-Za-z0-9_]{0,63}$/D'],
            'columns.*.visible' => 'required|boolean:strict',
            'columns.*.width' => 'sometimes|integer:strict|min:80|max:800',
        ],
    ];
}
