<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Panel;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\PanelIdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Auth\LoginController;
use LogicException;

final class PanelConfiguration
{
    public const MODULES = ['profile', 'devices', 'password_reset', 'google_auth', 'management', 'settings', 'logs', 'extensions'];

    public static function load(string $file): array
    {
        $panel = require $file;
        if (! is_array($panel)) {
            throw new LogicException("Invalid panel: $file");
        }
        foreach (['enabled' => true, 'management' => false, 'require_totp' => app()->isProduction(), 'login_captcha' => false] as $key => $default) {
            $panel += [$key => $default];
            if (! is_bool($panel[$key])) {
                throw new LogicException("Invalid $key: $file");
            }
        }
        $route = array_key_exists('route', $panel) ? $panel['route'] : [];
        if (! is_array($route) || array_diff_key($route, array_flip(['prefix', 'api_prefix', 'domain']))) {
            throw new LogicException("Invalid route: $file");
        }
        foreach (['prefix' => 'path', 'api_prefix' => 'api_prefix', 'domain' => 'domain'] as $from => $to) {
            if (! array_key_exists($from, $route)) {
                continue;
            }
            $value = $route[$from];
            if ($to !== 'domain' && is_string($value)) {
                $value = '/'.ltrim($value, '/');
            }
            if (array_key_exists($to, $panel) && $value !== $panel[$to]) {
                throw new LogicException("Conflicting $to: $file");
            }
            $panel[$to] = $value;
        }
        if (isset($panel['domain']) && (! is_string($panel['domain']) || $panel['domain'] === '' || ! filter_var($panel['domain'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))) {
            throw new LogicException("Invalid domain: $file");
        }
        if (array_key_exists('app_name', $panel)) {
            if (! is_string($panel['app_name']) || trim($panel['app_name']) === '') {
                throw new LogicException("Invalid app_name: $file");
            }
            $panel['app_name'] = strtolower(trim($panel['app_name']));
            $panel['lang_key'] ??= $panel['app_name'];
        }
        $modules = array_fill_keys(self::MODULES, true);
        $path = dirname($file).'/modules.php';
        $sources = [array_key_exists('modules', $panel) ? $panel['modules'] : [], is_file($path) ? require $path : []];
        foreach ($sources as $source) {
            if (! is_array($source) || array_diff_key($source, $modules) || count(array_filter($source, 'is_bool')) !== count($source)) {
                throw new LogicException("Invalid module settings: $file");
            }
        }
        if (array_intersect_key(...$sources)) {
            throw new LogicException("Duplicate module settings: $file");
        }
        $panel['modules'] = $sources[0] + $sources[1] + $modules;

        $auth = array_key_exists('auth', $panel) ? $panel['auth'] : [];
        $types = ['provider' => PanelIdentityProvider::class, 'controller' => LoginController::class];
        if (! is_array($auth)) {
            throw new LogicException("Invalid auth: $file");
        }
        foreach ($auth as $key => $class) {
            if (! isset($types[$key]) || ! is_string($class) || ! is_a($class, $types[$key], true) || ! (new \ReflectionClass($class))->isInstantiable()) {
                throw new LogicException("Invalid auth option $key: $file");
            }
        }

        return $panel;
    }

    public static function allowsPermission(array $panel, string $key): bool
    {
        $modules = $panel['modules'];

        return match (true) {
            str_starts_with($key, 'audit.'), str_starts_with($key, 'manage.blacklist.'), str_starts_with($key, 'manage.login.'), str_starts_with($key, 'manage.operation.') => $modules['logs'],
            str_starts_with($key, 'manage.devices.') => $modules['devices'],
            preg_match('~^manage\.(settings|brand|security|smtp|protection)\.~', $key) === 1 => $modules['settings'],
            str_starts_with($key, 'manage.') => $modules['management'],
            default => true,
        };
    }

    public static function allows(array $panel, string $endpoint): bool
    {
        $modules = $panel['modules'];

        return match (true) {
            str_starts_with($endpoint, 'password/') => $modules['password_reset'],
            str_starts_with($endpoint, 'profile/devices') => $modules['profile'] && $modules['devices'],
            str_starts_with($endpoint, 'devices') => $modules['devices'],
            str_starts_with($endpoint, 'manage/mailbox/') || $endpoint === 'security/password' => $modules['profile'],
            $endpoint === 'security/disable' => $modules['profile'] && $modules['google_auth'],
            str_starts_with($endpoint, 'business/'), str_starts_with($endpoint, 'actions/') => $modules['extensions'],
            str_starts_with($endpoint, 'logs/') => $modules['logs'],
            str_starts_with($endpoint, 'blacklist/') => $panel['management'] && $modules['logs'],
            in_array($endpoint, ['manage/security/read', 'manage/security/edit'], true) && $panel['id'] === 'admin' => $panel['management'] && $modules['settings'],
            str_starts_with($endpoint, 'manage/security/') => $panel['management'] && $panel['login_captcha'] && $modules['settings'],
            preg_match('~^manage/(settings|brand|smtp|protection)/~', $endpoint) === 1 => $panel['management'] && $modules['settings'],
            str_starts_with($endpoint, 'manage/') => $panel['management'] && $modules['management'],
            default => true,
        };
    }
}
