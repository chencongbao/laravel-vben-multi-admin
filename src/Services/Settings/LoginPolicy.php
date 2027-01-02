<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Settings\SettingsRequest;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\SettingsScope;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginCaptcha;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\Factors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class LoginPolicy
{
    private const DEFAULTS = ['enabled' => true, 'trigger' => 'always', 'risk' => true, 'require_totp' => false, 'mode' => 'random', 'types' => ['SLIDER_V2', 'CURVE2', 'ROTATE', 'PUZZLE'], 'ttl' => 90, 'proof_ttl' => 120, 'failures' => 5, 'minutes' => 10];

    public static function scope(string $id): string
    {
        return SettingsScope::forPanel($id);
    }

    public static function available(array $p): array
    {
        $all = ['SLIDER_V2', 'CURVE2', 'ROTATE', 'PUZZLE', 'SLIDER', 'CONCAT', 'WORD_IMAGE_CLICK', 'RISE', 'DRAW', 'CURVE', 'CURVE3', 'ANGLE'];
        if (function_exists('imagettftext') && is_readable($p['captcha_font'] ?? '')) {
            array_push($all, 'SCRATCH', 'ICON', 'ORDER', 'MEANING');
        }

        return $all;
    }

    public static function read(array $p): array
    {
        $row = Models\Settings\LoginPolicy::query()->toBase()->where('scope', self::scope($p['id']))->first();
        $policy = $row ? json_decode($row->content, true, 16, JSON_THROW_ON_ERROR) + self::DEFAULTS : self::DEFAULTS;
        $policy['require_totp'] = $p['require_totp'] || $policy['require_totp'];

        return ['version' => $row->version ?? 'initial'] + $policy;
    }

    public static function setRequired(string $id, bool $required, string $version): void
    {
        $scope = self::scope($id);
        $query = Models\Settings\LoginPolicy::query()->toBase()->where('scope', $scope);
        $row = $query->lockForUpdate()->first();
        if (($row->version ?? 'initial') !== $version) {
            throw new Denied('stale_policy', 409);
        }
        $content = $row ? json_decode($row->content, true, 16, JSON_THROW_ON_ERROR) : self::DEFAULTS;
        $content['require_totp'] = $required;
        $query->updateOrInsert(['scope' => $scope], ['version' => (string) Str::uuid(), 'content' => json_encode($content, JSON_THROW_ON_ERROR)]);
    }

    public static function handle(Request $r, array $p, Context $ctx, Factors $factor, IdentityProvider $identity, string $endpoint, array &$event, array &$details, bool $google = false): array
    {
        $edit = $endpoint === 'manage/security/edit';
        $prefix = $ctx->panel.'.manage.';
        $event['permission'] = $prefix.'security.'.($edit ? 'edit' : 'read');
        if (array_diff([$event['permission'], $prefix.'security.read', $prefix.'settings.read'], $ctx->permissions) || ((! $google || $p['id'] === 'admin') && ($p['security_subject'] ?? $p['super_admin_subject'] ?? null) !== $ctx->subject)) {
            throw new Denied('missing_permission');
        }
        if (strlen($r->getContent()) > 131072) {
            throw new Denied('invalid_size', 422);
        }
        $captchaOnly = $edit && ! array_key_exists('require_totp', $r->json()->all());
        if ($google && $edit && ($captchaOnly || array_key_exists('enabled', $r->json()->all()))) {
            throw new Denied('invalid_fields', 422);
        }
        $totpOnly = $edit && ! $captchaOnly && ! array_key_exists('enabled', $r->json()->all());
        $rules = $captchaOnly ? 'manage/security/captcha-only' : $endpoint;
        $input = SettingsRequest::check($r, $totpOnly ? 'manage/security/totp-only' : $rules);
        $current = self::read($p);
        $meta = ['available' => self::available($p), 'mandatory' => $p['require_totp']];
        if ($endpoint === 'manage/security/read') {
            return $google ? self::googleState($current, $meta) : $current + $meta;
        }
        if ($totpOnly) {
            $input += $current;
        }
        if ($captchaOnly) {
            $input['require_totp'] = $current['require_totp'];
        }
        if ($edit) {
            $input['trigger'] ??= $current['trigger'];
        }
        if (! $edit) {
            if (! RateLimiter::attempt('vma:preview:'.$ctx->panel.':'.$ctx->account, 60, fn () => true, 60)) {
                throw new Denied('rate_limited', 429);
            }
            if (isset($input['type']) && ! in_array($input['type'], $meta['available'], true)) {
                throw new Denied('invalid_type', 422);
            }

            return LoginCaptcha::run($r, $p, $current, $input, 'preview:'.$ctx->account);
        }
        if ($input['version'] !== $current['version']) {
            throw new Denied('stale_policy', 409);
        }
        if (array_diff($input['types'], $meta['available']) || ($input['mode'] === 'fixed' && count($input['types']) !== 1) || ($input['mode'] === 'smart' && ! $input['risk']) || ($p['require_totp'] && ! $input['require_totp'])) {
            throw new Denied('invalid_policy', 422);
        }
        if (! $captchaOnly && ! $totpOnly) {
            if (RateLimiter::tooManyAttempts('vma:otp:'.$ctx->panel.':'.$ctx->account, 5)) {
                throw new Denied('rate_limited', 429);
            }
            $factor->reauthenticate($identity, $input);
        }
        $content = array_intersect_key($input, self::DEFAULTS);
        $version = (string) Str::uuid();
        Models\Settings\LoginPolicy::query()->toBase()->updateOrInsert(['scope' => self::scope($p['id'])], ['version' => $version, 'content' => json_encode($content, JSON_THROW_ON_ERROR)]);
        $details['before'] = $current;
        $details['after'] = ['version' => $version] + $content;
        if (! $captchaOnly && ! $totpOnly) {
            $details['reason'] = $input['reason'];
        }

        return $google ? self::googleState($details['after'], $meta) : $details['after'] + $meta;
    }

    private static function googleState(array $state, array $meta): array
    {
        return ['version' => $state['version'], 'require_totp' => $state['require_totp'], 'mandatory' => $meta['mandatory']];
    }
}
