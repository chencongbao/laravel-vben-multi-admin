<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Management;

use Illuminate\Database\Eloquent\Model;

final class Device extends Model
{
    protected $table = 'vma_devices';

    public $timestamps = false;

    public const AUDIT_ENUMS = ['state' => ['active' => 'online', 'revoked' => 'revoked']];

    public const AUDIT_FIELDS = ['state'];
}
