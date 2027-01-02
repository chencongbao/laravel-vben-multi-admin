<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Logging;

use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\ActivitySchema as ModuleClass;

/** @deprecated Use the module namespace. */
class_alias(ModuleClass::class, __NAMESPACE__.'\\ActivitySchema');
