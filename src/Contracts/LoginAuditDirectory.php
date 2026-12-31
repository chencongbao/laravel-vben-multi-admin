<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Contracts;

use Illuminate\Database\Eloquent\Model;

// Look up a unique login target for audit only. Never treat it as the actor.
interface LoginAuditDirectory
{
    public function loginTarget(string $username, int $type): ?Model;
}
