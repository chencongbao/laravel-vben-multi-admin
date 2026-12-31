<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Security;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class Fields extends FormRequest
{
    public const OTP = ['required', 'string', 'regex:/^[0-9]{6}$/D'];

    public const REAUTH = ['username' => 'required|string|max:128', 'password' => 'required|string|max:512'];

    public const PAGE = ['page' => 'sometimes|integer|min:1|max:1000'];

    public const LOG = self::PAGE + ['id' => ['sometimes', 'required', 'integer', 'min:1']] + \Chencongbao\LaravelVbenMultiAdmin\Query\ListQuery::RULES + [
        'root_only' => 'sometimes|in:1',
        'source' => ['sometimes','string','regex:/^[a-z][a-z0-9-]{0,47}$/D'],
        'method' => 'sometimes|in:GET,POST',
        'username' => ['sometimes','required','string','max:128','regex:/^[^\pC]+$/uD'],
        'ip'=>'sometimes|ip',
        'start_time'=>'required_with:end_time|date_format:Y-m-d H:i:s',
        'end_time'=>'required_with:start_time|date_format:Y-m-d H:i:s|after_or_equal:start_time',
        'endpoint' => ['sometimes','string','max:150','regex:~^[a-zA-Z0-9_./-]+$~D'],
        'trace' => 'sometimes|uuid', 'account' => 'sometimes|string|max:100', 'result' => 'sometimes|in:success,denied,error,pending', 'days' => 'sometimes|integer|in:1,7,30'];

    private const MAIL_WRITE = ['reason' => ['required', 'string', 'max:64', 'regex:/^[\pL\pN _.-]+$/uD'], 'version' => 'required|string|size:64'];

    private const RECHECK = ['login' => 'required|string|max:128', 'password' => 'required|string|max:512', 'otp' => ['sometimes', 'string', 'regex:/^[0-9]{6}$/D']];

    private const EMAIL = ['email' => 'required|string|max:254|email:rfc'];

    public const RULES = [
        'manage/security/read' => [],
        'manage/security/edit' => self::RECHECK + [
            'version' => 'required|string|max:64', 'reason' => self::MAIL_WRITE['reason'],
            'enabled' => 'required|boolean:strict', 'risk' => 'required|boolean:strict', 'require_totp' => 'required|boolean:strict',
            'mode' => 'required|string|in:fixed,random,smart', 'types' => 'required|array|list|min:1|max:16', 'types.*' => 'required|string|distinct|max:24',
            'ttl' => 'required|integer:strict|between:30,300', 'proof_ttl' => 'required|integer:strict|between:30,300',
            'failures' => 'required|integer:strict|between:3,20', 'minutes' => 'required|integer:strict|between:1,60'],
        'manage/security/preview' => ['type' => 'required|string|max:24'],
        'manage/security/check' => ['id' => ['required', 'string', 'regex:/^[0-9a-f]{48}$/D'], 'data' => 'required|array'],
        'manage/brand/read' => [],
        'manage/brand/edit' => self::RECHECK + [
            'reason' => self::MAIL_WRITE['reason'], 'version' => 'required|string|max:64',
            'logo_mode' => 'required|string|in:initials,payment,custom',
            'logo_text' => ['present', 'nullable', 'string', 'regex:/^[\pL\pN]{1,3}$/uD'],
            'logo_color' => ['present', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'brand' => 'required|string|max:32', 'brand_en' => 'present|nullable|string|max:48', 'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'title' => 'present|nullable|string|max:48', 'subtitle' => 'present|nullable|string|max:120',
            'title_en' => 'present|nullable|string|max:64', 'subtitle_en' => 'present|nullable|string|max:160',
            'logo' => 'present|nullable|string|max:165000', 'favicon' => 'present|nullable|string|max:165000', 'hero' => 'present|nullable|string|max:805000'],
        'manage/smtp/read' => [],
        'manage/smtp/edit' => self::MAIL_WRITE + self::RECHECK + [
            'host' => ['required', 'string', 'max:253', 'regex:/^(?=.{3,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/iD'],
            'port' => 'required|integer:strict|in:465,587', 'username' => ['required', 'string', 'max:254', 'regex:/^[^\pC]+$/uD'], 'secret' => ['sometimes', 'required', 'string', 'max:512', 'regex:/^[^\pC]+$/uD'], 'from' => 'required|string|max:254|email:rfc', 'name' => ['required', 'string', 'max:64', 'regex:/^[\pL\pN _.-]+$/uD'], 'enabled' => 'required|boolean:strict'],
        'manage/smtp/test' => self::MAIL_WRITE + self::EMAIL,
        'manage/mailbox/read' => [],
        'manage/mailbox/send' => self::MAIL_WRITE + self::EMAIL + ['id' => 'sometimes|integer:strict|min:1'],
        'manage/mailbox/verify' => self::MAIL_WRITE + self::RECHECK + self::EMAIL + ['code' => ['required', 'string', 'regex:/^[0-9]{8}$/D']],
        'password/request' => ['email' => 'required|string|max:254|email:rfc'],
        'password/reset' => ['email' => 'required|string|max:254|email:rfc', 'code' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/D'], 'password' => 'required|string|ascii|min:14|max:64|confirmed', 'password_confirmation' => 'required|string|max:64'],
        'security/password' => self::REAUTH + ['revision' => 'required|integer:strict|min:1', 'otp' => ['sometimes', 'string', 'regex:/^[0-9]{6}$/D'], 'new_password' => ['required', 'string', 'regex:/^[\x21-\x7e]{14,64}$/D', 'different:password', 'confirmed'], 'new_password_confirmation' => 'required|string|max:64'],
        'profile/devices' => self::PAGE + ['id' => 'sometimes|required|uuid'],
        'profile/devices/revoke' => ['id' => 'required|uuid', 'reason' => 'required|string|in:lost,unused,unknown'],
        'security/status' => [], 'security/lock' => [], 'security/unlock' => self::RECHECK,
        'security/start' => self::REAUTH + ['revision' => 'required|integer:strict|min:1'],
        'security/confirm' => ['challenge' => 'required|uuid', 'otp' => self::OTP],
        'security/disable' => self::REAUTH + ['otp' => self::OTP, 'revision' => 'required|integer:strict|min:1'],
        'preferences/columns' => ['page_key' => 'required|string|max:128'],
        'preferences/columns/save' => [
            'page_key' => 'required|string|max:128',
            'revision' => 'required|integer:strict|min:0|max:2147483647',
            'columns' => 'present|array|list|max:80',
            'columns.*' => 'array:field,visible,width',
            'columns.*.field' => ['required','string','distinct:strict','regex:/^[A-Za-z][A-Za-z0-9_]{0,63}$/D'],
            'columns.*.visible' => 'required|boolean:strict',
            'columns.*.width' => 'sometimes|integer:strict|min:80|max:800',
        ],
        'devices' => self::PAGE + ['id' => 'sometimes|required|uuid'],
        'devices/revoke' => ['id' => 'required|uuid', 'reason' => 'required|string|in:lost,unused,unknown'],
        'logs/login' => self::LOG,
        'logs/operation' => self::LOG,
    ];

    public static function check(Request $r, string $endpoint): array
    {
        $rules = self::RULES[$endpoint];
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
