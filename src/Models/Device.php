<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models;

use Illuminate\Database\Eloquent\Model;

final class Device extends Model
{
    protected $table = 'vma_devices';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['state'];
}
