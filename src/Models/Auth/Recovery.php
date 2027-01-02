<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Auth;

use Illuminate\Database\Eloquent\Model;

final class Recovery extends Model
{
    protected $table = 'vma_recovery';

    public $timestamps = false;

    public const AUDIT_FIELDS = [];
}
