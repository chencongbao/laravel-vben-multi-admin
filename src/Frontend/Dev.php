<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Symfony\Component\Process\Process;

final class Dev extends PanelCommand
{
    protected $signature = 'multi-admin:dev {--panel= : 后台标识} {--port=5173}';

    protected $description = '仅在本机启动单后台 Vite 热更新';

    public function handle(): int
    {
        $target = config('app.url');
        $port = $this->option('port');
        $id = $this->option('panel');
        $panels = (new Registry($this->root()))->all();
        if (! app()->environment('local') || ! preg_match('~^http://127\.0\.0\.1:[0-9]{2,5}$~D', $target) || ! isset($panels[$id]) || ! ctype_digit((string) $port) || $port < 1024 || $port > 65535) {
            $this->error('Requires local environment, APP_URL=http://127.0.0.1:PORT, --panel and valid port');

            return self::FAILURE;
        }
        $panel = $panels[$id];
        $public = array_intersect_key($panel, array_flip(['id', 'name', 'path', 'api_prefix', 'color', 'brand', 'logo', 'login_captcha', 'locales', 'default_locale', 'modules']));
        $app = dirname(__DIR__, 2).'/frontend/apps/web-antd';
        $vite = new Process([$app.'/../../node_modules/.bin/vite', '--host', '127.0.0.1', '--port', $port], $app, [
            'VMA_PANEL_ROOT' => resource_path('panels'), 'VMA_PANEL' => $id, 'VMA_DEV_META' => json_encode($public, JSON_THROW_ON_ERROR), 'VMA_DEV_API' => $panel['api_prefix'], 'VMA_DEV_TARGET' => $target, 'NODE_ENV' => 'development',
        ]);
        $vite->setTimeout(null);
        $this->info('http://127.0.0.1:'.$port.$panel['path']);

        return $vite->run(fn ($type, $line) => $this->output->write($line));
    }
}
