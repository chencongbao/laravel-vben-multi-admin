<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Panel;

use Chencongbao\LaravelVbenMultiAdmin\Http\Middleware\AuthorizeBusiness;
use Chencongbao\LaravelVbenMultiAdmin\Policies\BusinessPolicy;
use Illuminate\Support\Facades\Route;
use LogicException;
use ReflectionClass;
use ReflectionMethod;

final class BusinessRoutes
{
    public static function load(string $file, array $permissions, array $extra = []): array
    {
        $entries = is_file($file) ? require $file : [];
        if (! is_array($entries) || ! array_is_list($entries)) {
            throw new LogicException("Invalid business routes: $file");
        }
        $routes = [];
        foreach ([...$entries, ...$extra] as $entry) {
            $path = $entry['path'] ?? '';
            $method = $entry['method'] ?? '';
            $handler = $entry['controller'] ?? null;
            $policy = $entry['policy'] ?? null;
            $permission = $entry['permission'] ?? null;
            if (! is_array($entry) || array_diff_key($entry, array_flip(['path', 'method', 'controller', 'policy', 'permission', 'rules'])) ||
                ! is_array($entry['rules'] ?? []) || ! is_string($path) || strlen($path) > 120 || ! preg_match('~^[a-z][a-z0-9-]*(/[a-z][a-z0-9-]*)*(/\{record\})?$~D', $path)
                || ! in_array($method, ['GET', 'POST'], true) || isset($routes[$method.' business/'.$path])
                || ! is_string($permission) || ! isset($permissions[$permission])
                || ! is_string($policy) || ! is_subclass_of($policy, BusinessPolicy::class) || ! (new ReflectionClass($policy))->isInstantiable()
                || ! self::validController($handler)) {
                throw new LogicException("Invalid business route: $file");
            }
            $routes[$method.' business/'.$path] = $entry;
        }

        return $routes;
    }

    private static function validController(mixed $handler): bool
    {
        if (! is_array($handler) || ! array_is_list($handler) || count($handler) !== 2) {
            return false;
        }
        [$controller,$action] = $handler;
        if (! is_string($controller) || ! is_string($action) || ! preg_match('/^[a-z][a-zA-Z0-9]*$/D', $action) || ! method_exists($controller, $action)) {
            return false;
        }
        $method = new ReflectionMethod($controller, $action);

        return $method->isPublic() && ! $method->isStatic() && (new ReflectionClass($controller))->isInstantiable();
    }

    public static function register(array $panel): void
    {
        if (! $panel['modules']['extensions']) {
            return;
        }
        foreach ($panel['business'] as $entry) {
            $endpoint = 'business/'.$entry['path'];
            $name = str_replace(['/', '{record}'], ['.', '_id'], $endpoint);
            Route::match([$entry['method']], $panel['api_prefix'].'/'.$endpoint, $entry['controller'])
                ->where('record', '[1-9][0-9]{0,18}')
                ->defaults('panelId', $panel['id'])->defaults('endpoint', $endpoint)
                ->middleware(AuthorizeBusiness::class)
                ->name('multi.'.$panel['id'].'.'.$name.'.'.strtolower($entry['method']));
        }
    }
}
