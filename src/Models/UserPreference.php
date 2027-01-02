<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models;

use Chencongbao\LaravelVbenMultiAdmin\Models\Profile\UserPreference as ModuleClass;

/** @deprecated Use the module namespace. */
class_alias(ModuleClass::class, __NAMESPACE__.'\\UserPreference');
