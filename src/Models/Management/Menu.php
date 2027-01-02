<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Management;

use Illuminate\Database\Eloquent\Model;

final class Menu extends Model
{
    protected $table = 'vma_menus';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['label', 'active', 'position', 'order'];
}
