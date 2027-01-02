<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

use Chencongbao\LaravelVbenMultiAdmin\Messages;
use Chencongbao\LaravelVbenMultiAdmin\Models;

final class Operation
{
    private const MODELS = [
        'protection' => Models\Settings\LoginProtection::class,
        'blacklist' => Models\Logs\LoginBlacklist::class,
        'roles' => Models\Management\Role::class, 'menus' => Models\Management\Menu::class, 'permissions' => Models\Management\Permission::class,
        'dictionary' => Models\Management\DictionaryEntry::class, 'settings' => Models\Management\WorkspaceSetting::class,
        'brand' => Models\Settings\BrandSetting::class, 'smtp' => Models\Settings\MailSetting::class, 'mailbox' => Models\Profile\Mailbox::class,
        'security' => Models\Settings\LoginPolicy::class, 'devices' => Models\Management\Device::class, 'profile' => Models\Management\Device::class,
        'preferences' => Models\Profile\UserPreference::class, 'password' => Models\Auth\Recovery::class,
        'factor' => Models\Profile\Factor::class, 'assignment' => Models\Management\AccountRole::class,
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
        if (isset($data['model_activity'])) {
            $allowed = array_keys($data['model_activity']['fields']);
        } elseif ($class && (isset($data['before']) || isset($data['after']))) {
            $data['model_activity'] = ['table' => (new $class)->getTable(), 'fields' => array_combine($allowed, $allowed), 'enums' => defined($class.'::AUDIT_ENUMS') ? $class::AUDIT_ENUMS : [], 'kind' => 'explicit'];
        }
        if (isset($data['reason']) && ! isset($data['note'])) {
            $data['note'] = ActivitySchema::note($data['reason']);
        }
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
            'model_activity', 'action', 'note', 'device', 'session', 'user_type', 'roles', 'super_admin', 'captcha', 'totp', 'revoked', 'password_changed',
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
        $sourceTable = $data['model_activity']['table'] ?? self::table($row['endpoint']);
        $table = match ($sourceTable) {
            'vma_role_users','vma_factors','vma_mailboxes','vma_recovery' => 'users',
            'preview_accounts' => 'users', default => $sourceTable,
        };

        return hash('sha256', json_encode([$row['panel'], $row['scope'], $data['target_panel'] ?? $row['panel'], $table, $target,
            $table === 'vma_user_preferences' ? $row['account'] : null], JSON_THROW_ON_ERROR));
    }

    public static function text(string $key, ?string $locale = null): string
    {
        if (str_contains($key, '.') || str_contains($key, '::')) {
            return Messages::translate($key, [], $locale);
        }
        $name = 'multi-admin::activity.'.$key;
        $label = Messages::translate($name, [], $locale);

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
        if (! empty($data['action'])) {
            $action = $t($data['action']);
        } elseif (str_starts_with($path, 'actions/') && isset($data['model_activity']['kind'])) {
            $kind = $data['model_activity']['kind'];
            $action = $t($kind === 'created' ? 'model_created' : $kind).' '.$t($data['model_activity']['name'] ?? $data['model_activity']['table']);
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
            $target = preg_replace('/^(?:stats|summary):/', '', $target);
            $target = match (true) {
                str_starts_with($target, 'audit.') => $t(str_ends_with($target, '.login') ? 'loginLogs' : 'operationLogs').' ['.explode('.', $target)[1].']',
                default => $t(self::table('manage/'.explode('.', $target)[0].'/read')),
            };
        }
        $detail = '';
        if (($status === 'failed' || $row['reason'] === 'session_replaced') && $t($row['reason']) !== $row['reason']) {
            $status = $row['reason'];
        }
        if ($status === 'success' && isset($data['after']) && is_array($data['after'])) {
            $fields = array_keys(array_filter($data['after'], fn ($value, $key) => ($data['before'][$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
            $fields = array_intersect($fields, ['active', 'label', 'username', 'roles', 'permissions', 'menus', 'enabled', 'mode', 'require_totp', 'bind_ip', 'single_session', 'position', 'totp', 'page_size', 'columns', 'color', 'brand', 'logo_mode']);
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
        $meta = $data['model_activity'] ?? [];
        if (($meta['kind'] ?? null) === 'deleted') {
            $new = array_fill_keys(array_keys($old), null);
        }
        if (isset($new['columns'])) {
            return Models\Profile\UserPreference::columnChanges($old['columns'] ?? [], $new['columns'], self::text(...));
        }
        $result = [];
        $format = static function ($v, $key) use ($meta) {
            if ($key === 'translations' && is_array($v)) {
                return json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            }
            if (isset($meta['names'][$key]) && $v !== null) {
                return implode('、', array_map(fn ($id) => ($meta['names'][$key][$id] ?? '—').' (#'.$id.')', (array) $v)) ?: '—';
            }
            if (is_scalar($v) && isset($meta['enums'][$key][$v])) {
                return self::text($meta['enums'][$key][$v]);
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
            $result[] = ['relation' => isset($meta['names'][$key]), 'key' => $key, 'field' => self::text($meta['fields'][$key] ?? $key), 'before' => $format($prev, $key), 'after' => $format($value, $key)];
        }
        $masked = array_intersect($data['changed'] ?? [], ['logo', 'hero', 'favicon', 'host', 'from', 'name', 'username']);
        if ($data['credential_changed'] ?? false) {
            $masked[] = 'credential_changed';
        }
        $masked = array_unique(array_merge($masked, $meta['masked'] ?? []));
        foreach ($masked as $key) {
            $result[] = ['masked' => true, 'field' => self::text($key), 'before' => '—', 'after' => self::text('changed')];
        }

        return $result;
    }
}
