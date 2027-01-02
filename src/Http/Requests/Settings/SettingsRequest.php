<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\EndpointRequest;

final class SettingsRequest extends EndpointRequest
{
    private const CONFIG = [
        'login' => 'required_with:password,otp|string|max:128',
        'password' => 'required_with:login,otp|string|max:512',
        'otp' => self::RECHECK['otp'],
        'reason' => ['sometimes', ...self::MAIL_WRITE['reason']],
    ];

    private const CAPTCHA = [
        'version' => 'required|string|max:64',
        'enabled' => 'required|boolean:strict', 'risk' => 'required|boolean:strict',
        'trigger' => 'sometimes|string|in:always,after_failure',
        'mode' => 'required|string|in:fixed,random,smart', 'types' => 'required|array|list|min:1|max:16', 'types.*' => 'required|string|distinct|max:24',
        'ttl' => 'required|integer:strict|between:30,300', 'proof_ttl' => 'required|integer:strict|between:30,300',
        'failures' => 'required|integer:strict|between:3,20', 'minutes' => 'required|integer:strict|between:1,60'];

    protected const RULES = [
        'manage/security/read' => [],
        'manage/security/edit' => self::CAPTCHA + self::RECHECK + [
            'reason' => self::MAIL_WRITE['reason'], 'require_totp' => 'required|boolean:strict',
        ],
        'manage/security/totp-only' => ['version' => 'required|string|max:64', 'require_totp' => 'required|boolean:strict'],
        'manage/security/captcha-only' => self::CAPTCHA,
        'manage/security/preview' => ['type' => 'required|string|max:24'],
        'manage/security/check' => ['id' => ['required', 'string', 'regex:/^[0-9a-f]{48}$/D'], 'data' => 'required|array'],
        'manage/brand/read' => [],
        'manage/brand/edit' => self::CONFIG + [
            'translations' => 'sometimes|array',
            'version' => 'required|string|max:64',
            'logo_mode' => 'required|string|in:initials,payment,custom',
            'logo_text' => ['present', 'nullable', 'string', 'regex:/^[\pL\pN]{1,3}$/uD'],
            'logo_color' => ['present', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'brand' => 'required|string|max:32', 'brand_en' => 'present|nullable|string|max:48', 'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'title' => 'present|nullable|string|max:48', 'subtitle' => 'present|nullable|string|max:120',
            'title_en' => 'present|nullable|string|max:64', 'subtitle_en' => 'present|nullable|string|max:160',
            'logo' => 'present|nullable|string|max:165000', 'favicon' => 'present|nullable|string|max:165000', 'hero' => 'present|nullable|string|max:805000'],
        'manage/smtp/read' => [],
        'manage/smtp/edit' => self::CONFIG + [
            'version' => self::MAIL_WRITE['version'],
            'host' => ['required', 'string', 'max:253', 'regex:/^(?=.{3,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/iD'],
            'port' => 'required|integer:strict|between:1,65535',
            'encryption' => 'sometimes|string|in:auto,tls,starttls',
            'username' => ['required', 'string', 'max:254', 'regex:/^[^\pC]+$/uD'], 'secret' => ['sometimes', 'required', 'string', 'max:512', 'regex:/^[^\pC]+$/uD'], 'from' => 'required|string|max:254|email:rfc', 'name' => ['required', 'string', 'max:64', 'regex:/^[\pL\pN _.-]+$/uD'], 'enabled' => 'sometimes|boolean:strict'],
        'manage/smtp/test' => self::MAIL_WRITE + self::EMAIL,
        'manage/protection/read' => [],
        'manage/protection/edit' => [
            'require_totp' => 'required_with:policy_version|boolean:strict', 'policy_version' => 'required_with:require_totp|string|max:64',
            'bind_ip' => 'sometimes|boolean:strict', 'single_session' => 'sometimes|boolean:strict', 'panel_id' => 'required|string|max:48', 'enabled' => 'required|boolean:strict', 'allowlist_exempt' => 'sometimes|boolean:strict', 'threshold' => 'required|integer:strict|min:2|max:100', 'minutes' => 'required|integer:strict|min:1|max:1440', 'durations' => 'required|array|list|size:3', 'durations.*' => 'integer:strict|min:0|max:525600', 'revision' => 'required|integer:strict|min:0', 'reason' => 'sometimes|required|string|max:160'],
    ];
}
