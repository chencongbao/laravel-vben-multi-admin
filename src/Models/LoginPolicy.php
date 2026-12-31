<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models;

use Illuminate\Database\Eloquent\Model;

final class LoginPolicy extends Model
{
    protected $table = 'vma_login_policies';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['enabled', 'risk', 'require_totp', 'mode', 'types', 'ttl', 'proof_ttl', 'failures', 'minutes'];
}
