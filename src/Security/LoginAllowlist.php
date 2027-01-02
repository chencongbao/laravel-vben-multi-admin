<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Security;

use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginAllowlist as ModuleClass;

/** @deprecated Use the module namespace. */
class_alias(ModuleClass::class, __NAMESPACE__.'\\LoginAllowlist');
