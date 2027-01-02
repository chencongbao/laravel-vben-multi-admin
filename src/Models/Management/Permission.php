<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Management;

use Illuminate\Database\Eloquent\Model;

final class Permission extends Model
{
    protected $table = 'vma_permissions';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['label', 'active', 'position'];
}
