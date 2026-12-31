<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

final class MakePanel extends Scaffold
{
    protected $signature = 'multi-admin:make {name} {--user-type=} {--label=} {--path=} {--api-prefix=}';

    protected $description = '创建独立后台配置，不分配账号或权限';
}
