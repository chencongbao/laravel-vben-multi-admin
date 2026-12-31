<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

final class Build extends PanelCommand
{
    protected $signature = 'multi-admin:build {--panel= : 后台标识}';

    protected $description = '单独构建各后台前端';
}
