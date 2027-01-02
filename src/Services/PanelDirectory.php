<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services;

use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\PanelDirectory as ModuleClass;

/** @deprecated Use the module namespace. */
class_alias(ModuleClass::class, __NAMESPACE__.'\\PanelDirectory');
