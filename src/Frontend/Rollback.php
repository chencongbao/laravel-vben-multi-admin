<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

final class Rollback extends PanelCommand
{
    protected $signature = 'multi-admin:rollback {--panel= : 后台标识} {--version-id= : 目标版本号}';

    protected $description = '回滚指定后台到上个或指定的已发布版本';
}
