<?php

namespace Chencongbao\LaravelVbenMultiAdmin;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Locales;

final class Messages
{
    public static function locale(): string
    {
        $locales = app(Locales::class);

        return $locales->negotiate(request()->header('Accept-Language', ''), $locales->currentPanel());
    }

    public static function get(string $key, array $values = [], ?string $locale = null): string
    {
        return self::translate('multi-admin::messages.'.$key, $values, $locale);
    }

    public static function translate(string $key, array $values = [], ?string $locale = null): string
    {
        $locales = app(Locales::class);
        foreach ($locales->chain($locale ?? self::locale(), $locales->currentPanel()) as $code => $definition) {
            $language = str_starts_with($key, 'multi-admin::') ? $code : $definition['laravel'];
            $value = app('translator')->get($key, $values, $language, false);
            if (is_string($value) && $value !== $key && $value !== '') {
                return $value;
            }
        }

        return $key;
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
