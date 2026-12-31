<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models;

use Illuminate\Database\Eloquent\Model;

final class WorkspaceSetting extends Model
{
    protected $table = 'vma_workspace_settings';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['page_size', 'welcome'];
}
