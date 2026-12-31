<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models;

use Illuminate\Database\Eloquent\Model;

final class Role extends Model
{
    protected $table = 'vma_roles';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['code', 'label', 'active', 'permissions', 'menus'];
}
