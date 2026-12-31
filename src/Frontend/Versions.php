<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

final class Versions extends PanelCommand
{
    protected $signature = 'multi-admin:versions {--panel= : 后台标识}';

    protected $description = '查看后台构建、发布与回滚历史';
}
