<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Panel;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\Action;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LoginBlacklist;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Security\SecurityProfile;
use LogicException;

final class Registry
{
    private array $directories = [];

    private array $items = [];

    public function directory(string $id): string
    {
        $dir = $this->directories[$id] ?? throw new LogicException('Unknown panel');
        if (is_link($dir) || is_link($dir.'/panel.php')) {
            throw new LogicException('Unsafe panel directory');
        }

        return $dir;
    }

    public function __construct(string $root)
    {
        foreach (glob($root.'/*/panel.php') ?: [] as $file) {
            $dir = dirname($file);
            $p = PanelConfiguration::load($file);
            $id = $p['id'] ?? '';
            if (! is_string($id) || ! is_string($p['name'] ?? null) || ! preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $id) || ! trim($p['name']) ||
                ! is_int($p['user_type'] ?? null) || $p['user_type'] < 1 || $p['user_type'] > 65535 ||
                isset($this->items[$id]) || in_array($p['user_type'], array_column($this->items, 'user_type'), true)) {
                throw new LogicException("Invalid or duplicate panel: $file");
            }
            $this->directories[$id] = $dir;
            $activation = $dir.'/activation.json';
            if ($id !== 'admin' && (is_file($activation) || is_link($activation))) {
                $state = is_link($activation) ? null : json_decode(file_get_contents($activation), true);
                $p['enabled'] = ($state['enabled'] ?? false) === true && ($state['hash'] ?? null) === hash_file('sha256', $file);
            }
            foreach (['path', 'api_prefix'] as $key) {
                $path = $p[$key] ?? '';
                if (! is_string($path) || ! preg_match('~^(/[a-z0-9][a-z0-9_-]*)+$~D', $path)) {
                    throw new LogicException("Invalid $key: $file");
                }
            }
            self::checkPaths($p, ['path' => '/vendor/multi-admin', 'api_prefix' => '/vendor/multi-admin']);
            self::checkPaths(['path' => $p['path']], ['api_prefix' => $p['api_prefix']]);
            foreach ($this->items as $other) {
                self::checkPaths($p, $other);
            }
            $permissions = require $dir.'/permissions.php';
            Catalog::validate($p, $permissions);
            if (($p['management'] ?? false) === true) {
                $permissions += Catalog::definitions();
            }
            $menus = is_file($dir.'/menus.php') ? require $dir.'/menus.php' : [];
            $extra = BusinessModules::load($dir, $permissions, $menus);
            $routes = is_file($dir.'/routes.php') ? require $dir.'/routes.php' : [];
            foreach ($permissions as $key => $label) {
                if (! preg_match('/^[a-z][a-z0-9._-]{0,99}$/D', $key) || ! is_string($label) || ! trim($label)) {
                    throw new LogicException("Invalid permission: $file");
                }
            }
            $seen = [];
            foreach (['menus' => $menus, 'routes' => $routes] as $kind => $entries) {
                foreach ($entries as $entry) {
                    $path = $entry['path'] ?? '';
                    if ($kind === 'menus' && $path === 'workspace' && ($entry['permission'] ?? null) !== 'workspace.read') {
                        throw new LogicException("Reserved workspace menu: $file");
                    }
                    if (strlen($path) > 150 || ! isset($permissions[$entry['permission'] ?? '']) ||
                        ! preg_match('~^[a-z0-9-]+(/[a-z0-9-]+)*$~D', $path) || isset($seen[$kind][$path])) {
                        throw new LogicException("Invalid $kind: $file");
                    }
                    $seen[$kind][$path] = true;
                    if ($kind === 'menus' && ! trim($entry['title'] ?? '')) {
                        throw new LogicException("Missing menu title: $file");
                    }
                    if ($kind === 'routes' && (! in_array($entry['method'] ?? '', ['GET', 'POST'], true)
                        || ! is_a($entry['handler'] ?? '', Action::class, true))) {
                        throw new LogicException("Missing secured action: $file");
                    }
                }
            }
            if (isset($p['locales']) || isset($p['default_locale'])) {
                app(Locales::class)->preferred($p);
            }
            $p['security'] = SecurityProfile::load($dir.'/security.php');
            $business = BusinessRoutes::load($dir.'/routes/api.php', $permissions, $extra);
            $this->items[$id] = array_merge($p, compact('permissions', 'menus', 'routes', 'business'));
        }
        // Build after all directories are validated so their order is irrelevant.
        if (($this->items['admin']['management'] ?? false) && $this->items['admin']['user_type'] === 1) {
            $sources = [];
            foreach (['admin' => $this->items['admin']] + $this->items as $id => $source) {
                $sources[$id] = ['id' => $id, 'name' => $source['name']];
            }
            $this->items['admin']['log_sources'] = $sources;
            $this->items['admin']['permissions'] += Catalog::logGrants($sources);
            foreach (array_keys($sources) as $id) {
                foreach (['read', 'edit'] as $verb) {
                    $this->items['admin']['permissions']["manage.protection.$id.$verb"] =
                        'permission.protection_'.str_replace('-', '_', $id).'_'.$verb;
                }
            }
            foreach (LoginBlacklist::PERMISSIONS as $verb) {
                $this->items['admin']['permissions']['manage.blacklist.'.$verb] = 'permission.manage_blacklist_'.$verb;
            }
        }
    }

    public static function checkPaths(array $panel, array $other): void
    {
        $keys = ['path' => true, 'api_prefix' => true];
        foreach (array_intersect_key($panel, $keys) as $path) {
            foreach (array_intersect_key($other, $keys) as $old) {
                if (str_starts_with($old.'/', $path.'/') || str_starts_with($path.'/', $old.'/')) {
                    throw new LogicException('Overlapping panel or API paths');
                }
            }
        }
    }

    public function enabled(): array
    {
        return array_filter($this->items, static fn (array $panel): bool => $panel['enabled'] === true);
    }

    public function all(): array
    {
        return $this->items;
    }

    public function get(string $id): array
    {
        return $this->items[$id] ?? throw new LogicException('Unknown panel');
    }
}
