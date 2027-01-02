<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Console\Commands;

final class MakeClass extends MakeModule
{
    protected $signature = 'multi-admin:make-class {name} {--panel=} {--type=} {--dry-run}';

    protected $description = '生成单个控制器、请求、模型、资源、策略或服务类';
}
