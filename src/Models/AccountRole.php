<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models;

use Illuminate\Database\Eloquent\Model;

final class AccountRole extends Model
{
    protected $table = 'vma_user_roles';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['roles'];
}
