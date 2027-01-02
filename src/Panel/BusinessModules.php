<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Panel;

use LogicException;

final class BusinessModules
{
    public static function load(string $dir, array &$permissions, array &$menus): array
    {
        $routes = [];
        foreach (glob($dir.'/Modules/*/multi-admin.php') ?: [] as $file) {
            if (is_link($dir.'/Modules') || is_link(dirname($file)) || is_link($file)) {
                throw new LogicException('Unsafe module path');
            }
            $module = require $file;
            $key = $module['permission'] ?? null;
            if (! is_string($key) || ! str_starts_with($key, 'business.') || isset($permissions[$key]) || ! is_bool($module['enabled'] ?? null)) {
                throw new LogicException('Invalid module definition');
            }
            $permissions[$key] = $module['label'];
            if (! $module['enabled']) {
                continue;
            }
            $menus[] = ['path' => $module['path'], 'title' => $module['title'], 'permission' => $key];
            $routes[] = ['method' => 'GET', 'path' => $module['path'], 'permission' => $key, 'controller' => $module['controller'], 'policy' => $module['policy']];
        }

        return $routes;
    }
}
