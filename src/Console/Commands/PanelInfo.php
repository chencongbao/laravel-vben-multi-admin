<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Console\Commands;

final class PanelInfo extends InspectPanels
{
    protected $signature = 'multi-admin:info {--panel=}';

    protected $description = '显示指定后台的配置摘要';
}
