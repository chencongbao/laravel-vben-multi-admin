<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Installation;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\PanelStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

final class PanelGenerator
{
    private const TYPES = ['model' => 'Models', 'policy' => 'Policies', 'controller' => 'Http/Controllers', 'request' => 'Http/Requests', 'resource' => 'Http/Resources', 'service' => 'Services'];

    private function render(string $type, string $namespace, string $class, ?string $module): string
    {
        $stub = file_get_contents(dirname(__DIR__, 2).'/stubs/generator/'.$type.'.stub');
        $code = strtr($stub, [
            '{{namespace}}' => $namespace, '{{class}}' => $class,
            '{{request}}' => $module ? $module.'Request ' : '\Illuminate\Http\Request ',
            '{{model}}' => $module ? $module.'::class' : "throw new \\LogicException('Configure a scoped model')",
        ]);
        if (! in_array(T_CLASS, array_column(array_filter(token_get_all($code, TOKEN_PARSE), 'is_array'), 0), true)) {
            throw new LogicException('Invalid class template');
        }

        return $code;
    }

    public function generate(string $root, Registry $registry, array $panel, string $name, ?string $type, bool $dry): string
    {
        $id = $panel['id'];
        $dir = $registry->directory($id);
        $folder = basename($dir);
        foreach ([$folder, $name] as $part) {
            if (! preg_match('/^[A-Z][A-Za-z0-9]{0,39}$/D', $part)) {
                throw new LogicException('Expected StudlyCase name');
            }
        }
        if ($type !== null && ! isset(self::TYPES[$type])) {
            throw new LogicException('Unknown class type');
        }
        if (in_array(strtolower($name), ['model', 'context', 'datascope', 'businesspolicy', 'formrequest', 'jsonresource', 'request', 'self', 'parent', 'true', 'false', 'null', 'int', 'string', 'bool', 'float', 'object', 'void', 'never', 'mixed', 'iterable'], true)) {
            throw new LogicException('Reserved class name');
        }
        $base = 'App\\Panels\\'.$folder;
        $relative = $type ? self::TYPES[$type] : 'Modules';
        $parent = $dir;
        foreach (explode('/', $relative) as $part) {
            $parent .= '/'.$part;
            if (is_link($parent)) {
                throw new LogicException('Unsafe output path');
            }
        }
        $dest = $parent.'/'.$name.($type ? '.php' : '');
        if (file_exists($dest) || is_link($dest)) {
            throw new LogicException('Target already exists');
        }
        if ($type) {
            $files = [$name.'.php' => $this->render($type, $base.'\\'.str_replace('/', '\\', $relative), $name, null)];
        } else {
            $slug = Str::kebab($name);
            $permission = 'business.'.$slug.'.read';
            if (isset($panel['permissions'][$permission]) || in_array($slug, array_column($panel['menus'], 'path'), true) || isset($panel['business']['GET business/'.$slug]) ||
                DB::table('vma_permissions')->where(['panel_id' => $id, 'code' => $permission])->exists() ||
                DB::table('vma_role_permissions')->where('permission', $id.'.'.$permission)->exists()) {
                throw new LogicException('Module conflicts with existing definitions or grants');
            }
            $namespace = $base.'\\Modules\\'.$name;
            $files = [];
            foreach (array_keys(self::TYPES) as $kind) {
                $class = $name.($kind === 'model' ? '' : ucfirst($kind));
                $files[$class.'.php'] = $this->render($kind, $namespace, $class, $name);
            }
            $meta = ['enabled' => false, 'path' => $slug, 'title' => 'menu.'.$slug, 'permission' => $permission, 'label' => 'permission.'.$slug.'_read', 'controller' => [$namespace.'\\'.$name.'Controller', 'index'], 'policy' => $namespace.'\\'.$name.'Policy'];
            $files['multi-admin.php'] = "<?php\n\nreturn ".var_export($meta, true).";\n";
        }
        if ($dry) {
            return $dest;
        }
        File::ensureDirectoryExists($parent);
        $temp = $parent.'/.generate-'.bin2hex(random_bytes(12));
        if (! mkdir($temp, 0755)) {
            throw new LogicException('Cannot stage files');
        }
        try {
            foreach ($files as $file => $content) {
                if (file_put_contents($temp.'/'.$file, $content) !== strlen($content)) {
                    throw new LogicException('Incomplete generated file');
                }
            }
            if ($type) {
                if (! link($temp.'/'.$name.'.php', $dest)) {
                    throw new LogicException('Cannot create class');
                }
            } else {
                if (file_exists($dest) || is_link($dest) || ! rename($temp, $dest)) {
                    throw new LogicException('Cannot publish module');
                }
                try {
                    PanelStore::install([$id => (new Registry($root))->get($id)]);
                } catch (Throwable $e) {
                    if (! rename($dest, $temp)) {
                        throw new LogicException('Check generated module after failed catalog sync');
                    }
                    throw $e;
                }
            }
        } finally {
            if (is_dir($temp)) {
                File::deleteDirectory($temp);
            }
        }

        return $dest;
    }
}
