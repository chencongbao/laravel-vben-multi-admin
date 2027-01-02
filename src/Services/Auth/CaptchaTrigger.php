<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LoginBlacklist;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

final class CaptchaTrigger
{
    private static function key(string $panel, string $ip, array $policy): string
    {
        return 'vma:captcha-failed:'.hash('sha256', json_encode([$panel, LoginBlacklist::ip($ip), $policy['version']], JSON_THROW_ON_ERROR));
    }

    public static function required(string $panel, string $ip, array $policy): bool
    {
        return $policy['enabled'] && ($policy['trigger'] !== 'after_failure' || Cache::has(self::key($panel, $ip, $policy)));
    }

    public static function record(array $event, ?array $policy, string $reason): void
    {
        if ($event['endpoint'] !== 'login' || ! ($policy['enabled'] ?? false) || $policy['trigger'] !== 'after_failure') {
            return;
        }
        $key = self::key($event['panel'], $event['ip'], $policy);
        if (in_array($reason, ['invalid_account', 'invalid_or_used_otp'], true)) {
            if (! Cache::put($key, true, 900)) {
                throw new RuntimeException('Captcha state unavailable');
            }
        } elseif (in_array($reason, ['signed_in', 'enrollment_only'], true)) {
            Cache::forget($key);
        }
    }
}
