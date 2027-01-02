<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Settings;

use Illuminate\Database\Eloquent\Model;

final class LoginProtection extends Model
{
    protected $table = 'vma_login_protection';

    protected $primaryKey = 'panel_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['panel_id', 'require_totp', 'bind_ip', 'single_session', 'enabled', 'allowlist_exempt', 'threshold', 'minutes', 'durations', 'revision'];
}
