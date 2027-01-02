<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

abstract class EndpointRequest extends FormRequest
{
    public const OTP = ['required', 'string', 'regex:/^[0-9]{6}$/D'];

    public const REAUTH = ['username' => 'required|string|max:128', 'password' => 'required|string|max:512'];

    public const PAGE = ['page' => 'sometimes|integer|min:1|max:1000'];

    protected const MAIL_WRITE = ['reason' => ['required', 'string', 'max:64', 'regex:/^[\pL\pN _.-]+$/uD'], 'version' => 'required|string|size:64'];

    protected const RECHECK = ['login' => 'required|string|max:128', 'password' => 'required|string|max:512', 'otp' => ['sometimes', 'string', 'regex:/^[0-9]{6}$/D']];

    protected const EMAIL = ['email' => 'required|string|max:254|email:rfc'];

    protected const RULES = [];

    public function rules(): array
    {
        $endpoint = $this->route('endpoint');

        return static::RULES[$endpoint] ?? throw new Denied('invalid_fields', 422);
    }

    public static function check(Request $r, string $endpoint): array
    {
        $rules = static::RULES[$endpoint] ?? throw new Denied('invalid_fields', 422);
        $write = $r->isMethod('post');
        $input = $write ? $r->json()->all() : $r->query->all();
        if ($r->getRealMethod() !== $r->method() || ($write && (! $r->isJson() || $r->query->count())) ||
           (! $write && ! in_array($r->getContent(), ['', '[]', '{}'], true)) || array_diff_key($input, array_filter($rules, fn ($key) => ! str_contains($key, '.'), ARRAY_FILTER_USE_KEY)) ||
           Validator::make($input, $rules)->fails()) {
            throw new Denied('invalid_fields', 422);
        }

        return $input;
    }
}
