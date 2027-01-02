<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Locales;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelLabels;

final class BrandTranslations
{
    private const LIMITS = ['brand' => 48, 'title' => 64, 'subtitle' => 160];

    public static function read(array $panel, array $stored, bool $public): array
    {
        $locales = app(Locales::class);
        $texts = [];
        foreach ($locales->available($panel) as $code => $language) {
            $locale = $language['laravel'];
            $defaults = $public ? (PanelLabels::translations($locale, $panel['app_name'] ?? null)[$panel['id']]['login'] ?? []) : [];
            foreach (self::LIMITS as $field => $limit) {
                $legacy = isset($language['legacy']) ? $stored[$field.$language['legacy']] ?? null : null;
                $value = $legacy ?? $stored['translations'][$code][$field] ?? null;
                if ($value === null && $field === 'brand') {
                    $value = self::label($panel, $locale);
                }
                $text = trim($value ?? '');
                $texts[$code][$field] = $text === '' ? ($defaults[$field] ?? '') : $text;
            }
        }

        return $texts;
    }

    private static function label(array $panel, string $locale): string
    {
        $keys = isset($panel['lang_key']) ? [$panel['lang_key']] : [config('app.name'), config('laravel-vben-multi-admin.fallback_lang_key')];
        foreach ($keys as $key) {
            $key = strtolower(trim((string) $key));
            if (preg_match('/^[a-z0-9_-]+$/D', $key) && app('translator')->hasForLocale('admin.'.$key, $locale)) {
                $name = app('translator')->get('admin.'.$key, [], $locale, false);
                if (is_string($name)) {
                    return $name;
                }
            }
        }

        return '';
    }

    public static function legacy(array $data, array $texts): array
    {
        foreach (app(Locales::class)->available([]) as $code => $language) {
            if (! isset($language['legacy'], $texts[$code])) {
                continue;
            }
            foreach ($texts[$code] as $field => $text) {
                $data[$field.$language['legacy']] = $text;
            }
        }

        return $data;
    }

    public static function merge(array $panel, array $stored, array $input): array
    {
        $available = app(Locales::class)->available($panel);
        $texts = $stored['translations'] ?? [];
        foreach ($input['translations'] ?? [] as $code => $fields) {
            if (! isset($available[$code]) || ! is_array($fields) || array_diff_key($fields, self::LIMITS)) {
                throw new Denied('invalid_brand', 422);
            }
            foreach ($fields as $field => $value) {
                $limit = ($available[$code]['legacy'] ?? null) === '' ? ['brand' => 32, 'title' => 48, 'subtitle' => 120][$field] : self::LIMITS[$field];
                $value ??= '';
                if (! is_string($value) || mb_strlen($value) > $limit || preg_match('/[\pC<>]/u', $value)) {
                    throw new Denied('invalid_brand', 422);
                }
                $texts[$code][$field] = trim($value);
            }
        }
        // 旧客户端缺少 translations，保留其他语言，仅同步本次提交的旧字段。
        foreach ($available as $code => $language) {
            if (isset($language['legacy'])) {
                foreach (self::LIMITS as $field => $limit) {
                    $texts[$code][$field] = trim($input[$field.$language['legacy']] ?? '');
                }
            }
        }

        return $texts;
    }
}
