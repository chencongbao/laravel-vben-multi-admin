<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models;

use Illuminate\Database\Eloquent\Model;

final class Factor extends Model
{
    protected $table = 'vma_factors';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['totp'];
}
