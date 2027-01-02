<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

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
        $input = $request->all();

        return $request->isJson() && ! $request->query->count() && ! array_diff_key($input, $rules + ($captcha ? ['captcha_token' => true] : [])) && ! Validator::make($input, $rules)->fails();
    }
}
