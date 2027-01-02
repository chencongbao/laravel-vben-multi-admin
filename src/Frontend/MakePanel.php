<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

final class MakePanel extends Scaffold
{
    protected $signature = 'multi-admin:make {name} {--user-type=} {--label=} {--path=} {--api-prefix=} {--domain=} {--app-name=} {--provider=} {--dry-run}';

    protected $description = '创建独立后台并注册日志分类和权限定义，不自动授权';
}
