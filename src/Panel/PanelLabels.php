<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Panel;

use Illuminate\Support\Str;

final class PanelLabels
{
    // Resolve per request, after authorization. Never expose other projects' dictionaries.
    public static function messages(array $panel, array $sources): array
    {
        $app = strtolower(trim(config('app.name', '')));
        $result = [];
        foreach (['zh-CN' => 'zh_CN', 'en-US' => 'en'] as $client => $locale) {
            $all = app('translator')->get('panels', [], $locale, false);
            $project = is_array($all[$app] ?? null) ? $all[$app] : [];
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
                $english = $locale === 'en';
                $fallback = $id === 'admin' ? ($english ? 'Admin' : '超管') : ($english ? Str::headline($id) : $source['name']);
                $name = is_string($entry['name'] ?? null) && trim($entry['name']) !== '' ? $entry['name'] : $fallback;
                $prefix = 'audit_'.str_replace('-', '_', $id);
                $suffixes = $english ? ['category' => ' Logs', 'login' => ' Login Logs', 'operation' => ' Operation Logs']
                    : ['category' => '日志', 'login' => '登录日志', 'operation' => '操作日志'];
                foreach ($suffixes as $kind => $suffix) {
                    $key = $kind === 'category' ? 'panel_'.$prefix : $prefix.'_'.$kind;
                    $label = $entry['logs'][$kind] ?? null;
                    $text = is_string($label) && trim($label) !== '' ? $label : $name.$suffix;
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
