<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Console\Commands;

final class DisablePanel extends EnablePanel
{
    protected $signature = 'multi-admin:disable {--panel=} {--dry-run}';

    protected $description = '停用业务后台并保留数据';
}
