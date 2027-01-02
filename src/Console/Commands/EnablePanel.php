<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Console\Commands;

use Chencongbao\LaravelVbenMultiAdmin\Installation\PanelHealth;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use LogicException;

class EnablePanel extends RegistryCommand
{
    protected $signature = 'multi-admin:enable {--panel=} {--dry-run}';

    protected $description = '预检并启用已安装的业务后台';

    protected bool $writes = true;

    protected function process(Registry $registry, array $panel, bool $dry): bool
    {
        $enable = $this->getName() === 'multi-admin:enable';
        if ($panel['id'] === 'admin') {
            throw new LogicException('Admin activation is managed by the host');
        }
        if ($enable) {
            $errors = app(PanelHealth::class)->issues($panel);
            if (app()->routesAreCached() || app()->configurationIsCached()) {
                $errors[] = 'Clear route and config caches first';
            }
            if ($errors) {
                foreach ($errors as $error) {
                    $this->error($error);
                }

                return false;
            }
        }
        $dir = $registry->directory($panel['id']);
        if (! $dry && $panel['enabled'] !== $enable) {
            $path = $dir.'/activation.json';
            if (is_link($path)) {
                throw new LogicException('Unsafe activation path');
            }
            $data = json_encode(['enabled' => $enable, 'hash' => hash_file('sha256', $dir.'/panel.php')], JSON_THROW_ON_ERROR);
            $tmp = $path.'.'.bin2hex(random_bytes(8));
            try {
                if (file_put_contents($tmp, $data) !== strlen($data) || ! rename($tmp, $path)) {
                    throw new LogicException('Cannot update activation');
                }
            } finally {
                if (is_file($tmp)) {
                    unlink($tmp);
                }
            }
        }
        $this->info(($dry ? 'Preview ' : '').$panel['id'].($enable ? ' enabled' : ' disabled').'. Refresh routes and restart persistent workers.');

        return true;
    }
}
