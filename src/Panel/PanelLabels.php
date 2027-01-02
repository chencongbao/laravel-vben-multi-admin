<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Panel;

use Chencongbao\LaravelVbenMultiAdmin\Messages;
use Illuminate\Support\Str;

final class PanelLabels
{
    public static function translations(string $locale, ?string $appName = null): array
    {
        $messages = app('translator')->get('panels', [], $locale, false);
        $name = strtolower(trim((string) ($appName ?? config('app.name'))));
        $fallback = config('laravel-vben-multi-admin.fallback_lang_key');
        $project = $messages[$name] ?? (is_string($fallback) ? ($messages[$fallback] ?? []) : []);

        return is_array($project) ? $project : [];
    }

    // Resolve per request, after authorization. Never expose other projects' dictionaries.
    public static function messages(array $panel, array $sources): array
    {
        $result = [];
        $locales = app(Locales::class);
        foreach ($locales->available($panel) as $client => $language) {
            $project = [];
            foreach (array_reverse($locales->chain($client, $panel)) as $entry) {
                $project = array_replace_recursive($project, self::translations($entry['laravel'], $panel['app_name'] ?? null));
            }
            $current = $project[$panel['id']] ?? [];
            $messages = [];
            foreach (['menu', 'permission'] as $group) {
                $messages[$group] = [];
                foreach ((array) ($current[$group] ?? []) as $key => $text) {
                    if (preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $key) && is_string($text) && trim($text) !== '') {
                        $messages[$group][$key] = $text;
                    }
                }
            }
            foreach ($sources as $source) {
                $id = $source['id'];
                $entry = $project[$id] ?? [];
                if (isset($source['app_name']) && $source['app_name'] !== ($panel['app_name'] ?? null)) {
                    foreach (array_reverse($locales->chain($client, $panel)) as $locale) {
                        $translated = self::translations($locale['laravel'], $source['app_name']);
                        $entry = array_replace_recursive($entry, $translated[$id] ?? []);
                    }
                }
                $fallback = $id === 'admin' ? Messages::get('adminName', [], $client) : ($source['name'] ?? Str::headline($id));
                $name = is_string($entry['name'] ?? null) && trim($entry['name']) !== '' ? $entry['name'] : $fallback;
                $prefix = 'audit_'.str_replace('-', '_', $id);
                $messages['menu']['source_'.$prefix] = $name;
                $base = 'protection_'.str_replace('-', '_', $id);
                $messages['permission'][$base.'_read'] = Messages::get('protectionRead', ['name' => $name], $client);
                $messages['permission'][$base.'_edit'] = Messages::get('protectionEdit', ['name' => $name], $client);
                foreach (['category' => 'logCategory', 'login' => 'logLogin', 'operation' => 'logOperation'] as $kind => $translation) {
                    $key = $kind === 'category' ? 'panel_'.$prefix : $prefix.'_'.$kind;
                    $label = $entry['logs'][$kind] ?? null;
                    $text = is_string($label) && trim($label) !== '' ? $label : Messages::get($translation, ['name' => $name], $client);
                    $messages['menu'][$key] = $text;
                    if ($kind !== 'category') {
                        $messages['permission'][$key] = $text;
                    }
                }
            }
            $result[$client] = $messages;
        }

        return $result;
    }
}
