<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Logs;

use Illuminate\Database\Eloquent\Model;

final class LoginBlacklist extends Model
{
    protected $table = 'vma_login_blacklists';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['panel_id', 'type', 'blocked_at', 'expires_at', 'released_at', 'enabled', 'allowlist_exempt', 'threshold', 'minutes', 'durations', 'revision'];
}
