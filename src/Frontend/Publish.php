<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

final class Publish extends PanelCommand
{
    protected $signature = 'multi-admin:publish {--panel= : 后台标识} {--version-id= : 目标版本号}';

    protected $description = '校验并发布前端版本';
}
