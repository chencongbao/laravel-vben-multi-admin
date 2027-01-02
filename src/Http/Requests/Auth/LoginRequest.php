<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\InputContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

final class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return ['username' => 'required|string|max:128', 'password' => 'required|string|max:512', 'otp' => ['sometimes', 'string', 'regex:/^[0-9]{6}$/D']];
    }

    public static function isValidLogin(Request $request, bool $captcha, array $extra = []): bool
    {
        $rules = (new self)->rules();
        foreach ($extra as $key => $rule) {
            if (! is_string($key) || ! preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $key) || isset($rules[$key]) || in_array($key, ['captcha_token', 'panel', 'panel_id', 'user_type', 'subject', 'provider', 'controller'], true)) {
                return false;
            }
        }
        $rules += $extra;
        if (! $captcha && $request->json('otp') !== null) {
            $rules['captcha_token'] = ['sometimes', 'string', 'regex:/^[a-f0-9]{64}$/D'];
        }
        if ($captcha) {
            $rules['captcha_token'] = 'sometimes|string|max:128';
        }
        InputContract::validated($request, $rules);

        return true;
    }
}
