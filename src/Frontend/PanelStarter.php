<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Locales;
use Illuminate\Filesystem\Filesystem;
use LogicException;

final class PanelStarter
{
    public function __construct(private Filesystem $files, private Locales $locales) {}

    public function create(string $root, array $panel, bool $dry): void
    {
        $id = $panel['id'];
        $target = $root.'/'.$id;
        if (! preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $id) || is_link($root) || is_link($target) || file_exists($target)) {
            throw new LogicException('Unsafe or existing frontend directory');
        }

        $files = [
            'router.json' => "[\n    { \"path\": \"workspace\", \"permission\": \"workspace.read\", \"view\": \"Dashboard.vue\" }\n]\n",
            'theme.json' => "{}\n",
            'Layout.vue' => $this->component('PanelLayout', 'layout'),
            'views/Dashboard.vue' => $this->component('Dashboard', 'workspace'),
        ];
        foreach (array_keys($this->locales->available($panel)) as $locale) {
            $files["locales/$locale/pages.json"] = "{}\n";
        }
        if ($dry) {
            return;
        }

        $this->files->ensureDirectoryExists($root);
        $stage = $root.'/.init-'.bin2hex(random_bytes(12));
        if (! mkdir($stage, 0755)) {
            throw new LogicException('Cannot stage frontend');
        }
        try {
            foreach ($files as $path => $content) {
                $this->files->ensureDirectoryExists(dirname($stage.'/'.$path));
                if ($this->files->put($stage.'/'.$path, $content) !== strlen($content)) {
                    throw new LogicException('Cannot write frontend');
                }
            }
            if (file_exists($target) || is_link($target) || ! rename($stage, $target)) {
                throw new LogicException('Cannot initialize frontend');
            }
        } finally {
            if (is_dir($stage)) {
                $this->files->deleteDirectory($stage);
            }
        }
    }

    private function component(string $name, string $alias): string
    {
        return "<script setup lang=\"ts\">\nimport $name from '@panel/$alias';\n</script>\n\n<template>\n    <$name />\n</template>\n";
    }
}
