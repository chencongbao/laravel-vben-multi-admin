<?php

namespace Chencongbao\LaravelVbenMultiAdmin;

final class Messages
{
    public static function locale(): string
    {
        return request()->getPreferredLanguage(['zh', 'en']) === 'en' ? 'en-US' : 'zh-CN';
    }

    public static function get(string $key, array $values = [], ?string $locale = null): string
    {
        return trans('multi-admin::messages.'.$key, $values, $locale ?? self::locale());
    }

    public static function error(int $status): string
    {
        return self::get(match ($status) {
            401 => 'unauthorized', 403 => 'forbidden', 409 => 'conflict', 422 => 'invalid',
            423 => 'locked', 428 => 'expired', 429 => 'limited', 502 => 'delivery',
            default => 'unavailable',
        });
    }
}
