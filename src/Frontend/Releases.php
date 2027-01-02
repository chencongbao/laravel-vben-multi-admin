<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

final class Releases
{
    private string $private;

    private string $public;

    private string $id;

    public function __construct(array $panel)
    {
        $this->id = $panel['id'];
        if (! preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $this->id)) {
            throw new RuntimeException('Invalid panel');
        }
        $this->private = storage_path('multi-admin/'.$this->id);
        $this->public = public_path('vendor/multi-admin/'.$this->id);
        foreach ([dirname($this->private), $this->private, public_path('vendor'), dirname($this->public), $this->public] as $folder) {
            if (is_link($folder)) {
                throw new RuntimeException('Unsafe release directory');
            }
        }
    }

    public function state(): array
    {
        $file = $this->private.'/state.json';

        if (is_link($file)) {
            throw new RuntimeException('Unsafe release metadata');
        }

        return is_file($file) ? $this->json($file) : ['latest' => null, 'current' => null, 'previous' => null, 'published' => [], 'history' => []];
    }

    private function json(string $path): array
    {
        return json_decode(File::get($path), true, 32, JSON_THROW_ON_ERROR);
    }

    private function atomic(string $path, array $data): void
    {
        $temp = $path.'.'.bin2hex(random_bytes(6));
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($temp, $json) !== strlen($json) || ! rename($temp, $path)) {
            throw new RuntimeException('Failed to switch release metadata');
        }
    }

    public function revision(array $state): string
    {
        return hash('sha256', json_encode([$this->id, $state], JSON_THROW_ON_ERROR));
    }

    public function run(string $action, ?string $version = null, ?string $revision = null): string
    {
        File::ensureDirectoryExists($this->private, 0700);
        if (is_link($this->private.'/release.lock')) {
            throw new RuntimeException('Unsafe release lock');
        }
        $lock = fopen($this->private.'/release.lock', 'c');
        if (! $lock) {
            throw new RuntimeException('Cannot open release lock');
        }
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Panel release in progress');
            }
            $s = $this->state();
            if ($revision !== null && (! hash_equals($this->revision($s), $revision) || $version === null || $version === $s['current'] ||
                ! match ($action) {
                    'publish' => $version === $s['latest'] && ! isset($s['published'][$version]),
                    'rollback' => isset($s['published'][$version]),
                    default => false,
                })) {
                throw new Denied('stale_release', 409);
            }
            if ($action === 'install') {
                if ($s['current']) {
                    $this->verify($this->public.'/'.$s['current'], $this->manifest($s['current'])['files']);

                    return $s['current'];
                }
                $version = $this->prebuilt(true);
                $s['latest'] ??= $version;
                $action = 'publish';
            }
            if ($action === 'build') {
                $version = $this->build();
                $s['latest'] = $version;
            } else {
                if (! in_array($action, ['publish', 'rollback'], true)) {
                    throw new RuntimeException('Unknown action');
                }
                $version ??= $action === 'rollback' ? $s['previous'] : $s['latest'];
                if (! $version) {
                    throw new RuntimeException('No matching build or previous release');
                }
                $manifest = $this->manifest($version);
                if (! isset($s['published'][$version])) {
                    if ($action === 'rollback') {
                        throw new RuntimeException('Target has never been published');
                    }
                    $this->publish($version, $manifest);
                    $s['published'][$version] = gmdate('c');
                }
                $this->verify($this->public.'/'.$version, $manifest['files']);
                if ($version === $s['current']) {
                    return $version;
                }
                $s['previous'] = $s['current'];
                $s['current'] = $version;
            }
            $s['history'][] = ['at' => gmdate('c'), 'action' => $action, 'version' => $version, 'current' => $s['current']];
            $this->atomic($this->private.'/state.json', $s);

            return $version;
        } finally {
            fclose($lock);
        }
    }

    public function prebuilt(bool $import = false): string
    {
        $root = dirname(__DIR__, 2).'/resources/prebuilt/'.$this->id;
        $assets = $root.'/assets';
        $m = $this->json($root.'/manifest.json');
        $version = $m['version'];
        if ($m['panel'] !== $this->id || ! preg_match('/^[0-9]{14}-[a-f0-9]{10}$/D', $version)
            || ! $m['files'] || is_link($assets.'/index.html')
            || ! hash_equals($m['html'], hash_file('sha256', $assets.'/index.html'))
            || $this->hashes($assets, true) !== $m['files']) {
            throw new RuntimeException('Invalid bundled frontend');
        }
        if (! $import) {
            return $version;
        }
        $dir = $this->private.'/'.$version;
        if (is_link($dir)) {
            throw new RuntimeException('Invalid release directory');
        }
        if (! is_dir($dir)) {
            $stage = $this->private.'/.import-'.bin2hex(random_bytes(6));
            try {
                if (! File::copyDirectory($assets, $stage.'/dist')) {
                    throw new RuntimeException('Asset import failed');
                }
                $this->atomic($stage.'/manifest.json', $m);
                if (! rename($stage, $dir)) {
                    throw new RuntimeException('Cannot promote imported build');
                }
            } finally {
                if (is_dir($stage)) {
                    File::deleteDirectory($stage);
                }
            }
        }
        if ($this->manifest($version) !== $m) {
            throw new RuntimeException('Release collision');
        }

        return $version;
    }

    private function build(): string
    {
        $version = gmdate('YmdHis').'-'.bin2hex(random_bytes(5));
        $dir = $this->private.'/'.$version;
        $app = dirname(__DIR__, 2).'/frontend/apps/web-antd';
        $vite = $app.'/../../node_modules/.bin/vite';
        if (! is_file($vite)) {
            throw new RuntimeException('Install frontend dependencies first');
        }
        $base = '/vendor/multi-admin/'.$this->id.'/'.$version.'/';
        File::ensureDirectoryExists($dir, 0700);
        $process = new Process([$vite, 'build', '--mode', 'production', '--base', $base, '--outDir', $dir.'/dist'], $app, ['VMA_PANEL_ROOT' => resource_path('panels'), 'VMA_PANEL' => $this->id, 'VMA_DEV_META' => false, 'NODE_ENV' => 'production']);
        $process->setTimeout(600);
        if ($process->run() !== 0) {
            throw new RuntimeException('Vite build failed. Check Node, dependencies and the panel workspace. ');
        }
        $html = File::get($dir.'/dist/index.html');
        $files = $this->hashes($dir.'/dist', true);
        if (! str_contains($html, '<head>') || ! preg_match_all('~(?:src|href)="([^"]+)"~', $html, $matches)) {
            throw new RuntimeException('Missing HTML entry');
        }
        foreach ($matches[1] as $url) {
            if (! str_starts_with($url, $base) || ! isset($files[substr($url, strlen($base))])) {
                throw new RuntimeException('Invalid asset reference');
            }
        }
        $this->atomic($dir.'/manifest.json', ['panel' => $this->id, 'version' => $version, 'html' => hash('sha256', $html), 'files' => $files]);

        return $version;
    }

    private function manifest(string $version): array
    {
        if (! preg_match('/^[0-9]{14}-[a-f0-9]{10}$/D', $version)) {
            throw new RuntimeException('Invalid release version');
        }
        $dir = $this->private.'/'.$version;
        if (is_link($dir) || is_link($dir.'/dist') || is_link($dir.'/dist/index.html') || is_link($dir.'/manifest.json')) {
            throw new RuntimeException('Unsafe release metadata');
        }
        $m = $this->json($dir.'/manifest.json');
        if ($m['panel'] !== $this->id || $m['version'] !== $version || ! $m['files'] || ! hash_equals($m['html'], hash_file('sha256', $dir.'/dist/index.html'))) {
            throw new RuntimeException('Release metadata mismatch');
        }

        return $m;
    }

    public function verifyCurrent(): void
    {
        [$version] = $this->entry();
        $this->verify($this->public.'/'.$version, $this->manifest($version)['files']);
    }

    public function entry(): array
    {
        $version = $this->state()['current'] ?? throw new RuntimeException('No active release');
        $this->manifest($version);
        if (! is_dir($this->public.'/'.$version) || is_link($this->public.'/'.$version)) {
            throw new RuntimeException('Active release missing');
        }

        return [$version, File::get($this->private.'/'.$version.'/dist/index.html')];
    }

    private function hashes(string $dir, bool $build = false): array
    {
        if (is_link($dir) || ! is_dir($dir)) {
            throw new RuntimeException('Missing or unsafe release directory');
        }
        $files = [];
        $tree = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($tree as $file) {
            if ($file->isLink()) {
                throw new RuntimeException('Symlinks are not permitted');
            }
            if ($file->isDir()) {
                continue;
            }
            $path = substr($file->getPathname(), strlen($dir) + 1);
            if ($build && $path === 'index.html') {
                continue;
            }
            if (! $file->isFile() || ! preg_match('~^(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.(?:css|js|woff2?|ttf|png|jpg|jpeg|webp|svg|ico|avif)$~D', $path) || preg_match('/\.(php\d*|phtml|phar)\./i', $path)) {
                throw new RuntimeException('Unexpected asset type');
            }
            $files[$path] = hash_file('sha256', $file->getPathname());
        }
        ksort($files);

        return $files;
    }

    private function verify(string $dir, array $files): void
    {
        if ($this->hashes($dir) !== $files) {
            throw new RuntimeException('Published assets failed integrity check');
        }
    }

    private function publish(string $version, array $manifest): void
    {
        $source = $this->private.'/'.$version.'/dist';
        if ($this->hashes($source, true) !== $manifest['files']) {
            throw new RuntimeException('Build integrity check failed');
        }
        foreach ([public_path('vendor'), dirname($this->public), $this->public] as $folder) {
            File::ensureDirectoryExists($folder);
        }
        $target = $this->public.'/'.$version;
        if (is_link($target)) {
            throw new RuntimeException('Unsafe release target');
        }
        if (file_exists($target)) {
            $this->verify($target, $manifest['files']);

            return;
        }
        $stage = $this->public.'/.stage-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($stage);
        try {
            foreach ($manifest['files'] as $file => $hash) {
                File::ensureDirectoryExists(dirname($stage.'/'.$file));
                if (! copy($source.'/'.$file, $stage.'/'.$file)) {
                    throw new RuntimeException('Asset copy failed');
                }
            }
            $this->verify($stage, $manifest['files']);
            if (! rename($stage, $target)) {
                throw new RuntimeException('Could not promote release');
            }
        } finally {
            if (is_dir($stage)) {
                File::deleteDirectory($stage);
            }
        }
    }
}
