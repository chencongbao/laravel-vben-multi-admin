<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Logging;

use Chencongbao\LaravelVbenMultiAdmin\Messages;
use Chencongbao\LaravelVbenMultiAdmin\Models;

final class Operation
{
    private const MODELS = [
        'roles' => Models\Role::class, 'menus' => Models\Menu::class, 'permissions' => Models\Permission::class,
        'dictionary' => Models\DictionaryEntry::class, 'settings' => Models\WorkspaceSetting::class,
        'brand' => Models\BrandSetting::class, 'smtp' => Models\MailSetting::class, 'mailbox' => Models\Mailbox::class,
        'security' => Models\LoginPolicy::class, 'devices' => Models\Device::class, 'profile' => Models\Device::class,
        'preferences' => Models\UserPreference::class, 'password' => Models\Recovery::class,
        'factor' => Models\Factor::class, 'assignment' => Models\AccountRole::class,
    ];

    private static function resource(string $path): string
    {
        if ($path === 'security/prune') {
            return 'system';
        }
        if ($path === 'manage/users/assign') {
            return 'assignment';
        }
        if (str_starts_with($path, 'security/') && $path !== 'security/prune') {
            return 'factor';
        }

        return explode('/', preg_replace('~^manage/~', '', $path))[0];
    }

    public static function table(string $path): string
    {
        $key = self::resource($path);
        $class = self::MODELS[$key] ?? null;

        return $class ? (new $class)->getTable() : match ($key) {
            'users','login','logout','me' => 'users', 'logs' => 'vma_events', default => 'system',
        };
    }

    public static function sanitize(string $path, array $data): array
    {
        $class = self::MODELS[self::resource($path)] ?? null;
        $allowed = $class ? $class::AUDIT_FIELDS : array_intersect($data['account_fields'] ?? [], ['created', 'label', 'username', 'active']);
        unset($data['account_fields'], $data['reason']);
        foreach (['before', 'after'] as $side) {
            if (! array_key_exists($side, $data)) {
                continue;
            }
            $value = $data[$side];
            $key = match ($path) {
                'manage/roles/logs','manage/roles/grant' => 'permissions',
                'manage/roles/menus' => 'menus','manage/users/assign' => 'roles',
                'devices/revoke','profile/devices/revoke' => 'state',default => null,
            };
            if ($key && (! is_array($value) || array_is_list($value))) {
                $value = [$key => $value];
            }
            $data[$side] = array_intersect_key((array) $value, array_flip($allowed));
        }

        // Keep request bodies, credentials and unregistered extension properties out of both stores.
        return array_intersect_key($data, array_flip([
            'device', 'session', 'user_type', 'roles', 'super_admin', 'captcha', 'totp', 'revoked', 'password_changed',
            'resource', 'target_panel', 'target', 'target_name', 'target_account', 'log_source', 'parent_trace', 'revision', 'checked_roles',
            'before', 'after', 'changed', 'enabled', 'credential_changed', 'filtered', 'filter_digest', 'selection_digest',
            'count', 'total', 'page', 'page_size', 'export', 'from', 'to', 'scope', 'expired_recovery', 'service', 'pending_count', 'session_count',
        ]));
    }

    private static function target(array $row, array $data): ?string
    {
        $path = $row['endpoint'];
        if (in_array($path, ['login', 'logout', 'me'], true) || str_starts_with($path, 'password/') || str_starts_with($path, 'security/')) {
            return $row['account'] ?? $row['target_account'] ?? $data['target_account'] ?? null;
        }
        if (in_array(self::resource($path), ['brand', 'smtp', 'settings', 'security'], true)) {
            return $row['panel'];
        }
        if (str_starts_with($path, 'logs/')) {
            return $data['log_source'] ?? null;
        }

        return isset($data['target']) ? (string) $data['target'] : null;
    }

    public static function objectKey(array $row, array $data): ?string
    {
        $target = self::target($row, $data);
        if (! $target || $target === 'new' || empty($row['scope'])) {
            return null;
        }
        $table = match (self::table($row['endpoint'])) {
            'vma_user_roles','vma_factors','vma_mailboxes','vma_recovery' => 'users',
            default => self::table($row['endpoint']),
        };

        return hash('sha256', json_encode([$row['panel'], $row['scope'], $data['target_panel'] ?? $row['panel'], $table, $target,
            $table === 'vma_user_preferences' ? $row['account'] : null], JSON_THROW_ON_ERROR));
    }

    public static function text(string $key, ?string $locale = null): string
    {
        if (str_contains($key, '.') || str_contains($key, '::')) {
            return $key;
        }
        $name = 'multi-admin::activity.'.$key;
        $label = trans($name, [], $locale ?? Messages::locale());

        return $label === $name ? $key : $label;
    }

    public static function describe(array $row, array $data, ?string $locale = null): string
    {
        $t = fn ($key) => self::text($key, $locale);
        $path = $row['endpoint'];
        $action = $t(in_array($path, ['menus', 'permissions'], true) ? $path.'_index' : $path);
        if ($action === $path) {
            $verb = basename($path);
            $action = str_starts_with($path, 'manage/') ? $t($verb).' '.$t(self::table($path)) : $t('operation').' '.$path;
        }
        if (isset($data['export'])) {
            $action = $t('export').' · '.$action;
        } elseif (str_starts_with($path, 'logs/') && isset($data['target'])) {
            $action = $t('detail').' · '.$action;
        }
        $target = self::target($row, $data);
        $status = match (true) {
            $row['reason'] === 'otp_required' => 'pending', $row['reason'] === 'smtp_accepted' => 'submitted',
            (int) $row['status'] === 200 => 'success',$row['reason'] === 'missing_permission' => 'denied',default => 'failed',
        };
        $actor = $row['username'] ?? ($row['account'] ?? $t('unknown'));
        if (! isset($row['account']) && $path === 'login') {
            $actor = $t('attempt').' '.$actor;
        }
        $panel = isset($data['target_panel']) && $data['target_panel'] !== $row['panel'] ? ' ['.$data['target_panel'].']' : '';

        $name = $data['target_name'] ?? $data['after']['username'] ?? $data['after']['code'] ?? null;
        if (str_starts_with($path, 'preferences/') && $target) {
            $target = match (true) {
                str_starts_with($target, 'audit.') => $t(str_ends_with($target, '.login') ? 'loginLogs' : 'operationLogs').' ['.explode('.', $target)[1].']',
                default => $t(self::table('manage/'.explode('.', $target)[0].'/read')),
            };
        }
        $detail = '';
        if ($status === 'failed' && $t($row['reason']) !== $row['reason']) {
            $status = $row['reason'];
        }
        if ($status === 'success' && isset($data['after']) && is_array($data['after'])) {
            $fields = array_keys(array_filter($data['after'], fn ($value, $key) => ($data['before'][$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
            $fields = array_intersect($fields, ['active', 'label', 'username', 'roles', 'permissions', 'menus', 'enabled', 'mode', 'require_totp', 'position', 'totp', 'page_size', 'columns', 'color', 'brand', 'logo_mode']);
            if ($fields) {
                $parts = [];
                foreach ($fields as $field) {
                    $prev = $data['before'][$field] ?? null;
                    $next = $data['after'][$field];
                    $part = $t($field);
                    if (is_bool($prev) && is_bool($next)) {
                        $part .= ' '.$t($prev ? 'on' : 'off').' → '.$t($next ? 'on' : 'off');
                    } elseif (is_int($prev) && is_int($next)) {
                        $part .= " $prev → $next";
                    } elseif (in_array($field, ['roles', 'permissions', 'menus'], true) && is_array($prev) && is_array($next)) {
                        $part .= ' +'.count(array_diff($next, $prev)).' / −'.count(array_diff($prev, $next));
                    }
                    $parts[] = $part;
                }
                $detail = ' · '.implode(' / ', $parts);
            }
        }

        return $actor.' · '.$action.$panel.($name ? ' '.$name : '').($target ? ' #'.$target : '').$detail.' · '.$t($status);
    }

    public static function changes(array $row, array $data): array
    {
        if ((int) $row['status'] !== 200) {
            return [];
        }
        $data = self::sanitize($row['endpoint'], $data + ['account_fields' => ['active', 'created', 'label', 'username']]);
        $old = $data['before'] ?? [];
        $new = $data['after'] ?? [];
        if (isset($new['columns'])) {
            return Models\UserPreference::columnChanges($old['columns'] ?? [], $new['columns'], self::text(...));
        }
        $result = [];
        $format = static function ($v, $key) {
            if ($key === 'state') {
                return self::text($v === 'active' ? 'online' : 'revoked');
            }
            if (in_array($key, ['mode', 'logo_mode'], true) && $v !== null) {
                return self::text($v);
            }
            if (is_bool($v)) {
                return self::text($v ? 'on' : 'off');
            }
            if ($v === null) {
                return '—';
            }
            if (is_array($v)) {
                return implode('、', array_map(fn ($item) => is_array($item)
                    ? ($item['field'] ?? '').' '.self::text(($item['visible'] ?? false) ? 'on' : 'off').' '.($item['width'] ?? '')
                    : (string) $item, $v)) ?: '—';
            }

            return (string) $v;
        };
        foreach ($new as $key => $value) {
            $prev = $old[$key] ?? null;
            if ($prev === $value) {
                continue;
            }
            $result[] = ['field' => self::text($key), 'before' => $format($prev, $key), 'after' => $format($value, $key)];
        }
        $masked = array_intersect($data['changed'] ?? [], ['logo', 'hero', 'favicon', 'host', 'from', 'name', 'username']);
        if ($data['credential_changed'] ?? false) {
            $masked[] = 'credential_changed';
        }
        foreach ($masked as $key) {
            $result[] = ['field' => self::text($key), 'before' => '—', 'after' => self::text('changed')];
        }

        return $result;
    }
}
