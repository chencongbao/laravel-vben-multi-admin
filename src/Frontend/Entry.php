<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Frontend;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\FrontendController;

// 兼容升级前的 Laravel 路由缓存。
class_alias(FrontendController::class, __NAMESPACE__.'\\Entry');
