<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Security;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LoginBlacklist;
use Illuminate\Console\Command;

final class ReleaseLoginIp extends Command
{
    protected $signature = 'multi-admin:unblock-ip {ip} {--panel=}';

    protected $description = 'Release an exact login IP in one panel or the global (*) scope';

    public function handle(Registry $registry): int
    {
        $key = $this->option('panel');
        if (! filter_var($this->argument('ip'), FILTER_VALIDATE_IP) || ($key !== '*' && ! isset($registry->all()[$key]))) {
            return self::INVALID;
        }
        $this->info('Released: '.LoginBlacklist::emergency($key, $this->argument('ip')));

        return self::SUCCESS;
    }
}
