<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Console\Commands;

final class Doctor extends InspectPanels
{
    protected $signature = 'multi-admin:doctor {--panel=}';

    protected $description = '检查身份、权限目录、数据表和前端完整性';
}
