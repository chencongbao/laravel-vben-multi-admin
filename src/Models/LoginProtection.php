<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models;

use Chencongbao\LaravelVbenMultiAdmin\Models\Settings\LoginProtection as ModuleClass;

/** @deprecated Use the module namespace. */
class_alias(ModuleClass::class, __NAMESPACE__.'\\LoginProtection');
