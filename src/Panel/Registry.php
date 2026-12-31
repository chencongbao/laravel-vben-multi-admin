<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Panel;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\Action;
use Chencongbao\LaravelVbenMultiAdmin\Management\Catalog;
use LogicException;

final class Registry
{
    private array $items = [];

    public function __construct(string $root)
    {
        foreach (glob($root.'/*/panel.php') ?: [] as $file) {
            $dir = dirname($file);
            $p = require $file;
            $p['require_totp'] ??= app()->isProduction();
            if (! is_bool($p['require_totp'])) {
                throw new LogicException('Invalid require_totp');
            }
            if (! is_bool($p['login_captcha'] ?? false)) {
                throw new LogicException('Invalid login_captcha');
            }
            $id = $p['id'] ?? '';
            if (! preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $id) || ! trim($p['name'] ?? '') ||
                ! is_int($p['user_type'] ?? null) || $p['user_type'] < 1 ||
                isset($this->items[$id]) || in_array($p['user_type'], array_column($this->items, 'user_type'), true)) {
                throw new LogicException("Invalid or duplicate panel: $file");
            }
            foreach (['path', 'api_prefix'] as $key) {
                $path = $p[$key] ?? '';
                if (! preg_match('~^(/[a-z0-9][a-z0-9_-]*)+$~D', $path)) {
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
            $this->items[$id] = array_merge($p, compact('permissions', 'menus', 'routes'));
        }
        // Build after all directories are validated so their order is irrelevant.
        if (($this->items['admin']['management'] ?? false) && $this->items['admin']['user_type'] === 1) {
            $sources = [];
            foreach (['admin' => $this->items['admin']] + $this->items as $id => $source) {
                $sources[$id] = ['id' => $id, 'name' => $source['name']];
            }
            $this->items['admin']['log_sources'] = $sources;
            $this->items['admin']['permissions'] += Catalog::logGrants($sources);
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

    public function all(): array
    {
        return $this->items;
    }

    public function get(string $id): array
    {
        return $this->items[$id] ?? throw new LogicException('Unknown panel');
    }
}
