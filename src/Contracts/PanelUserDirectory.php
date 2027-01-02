<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Contracts;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Illuminate\Database\Eloquent\Model;

interface PanelUserDirectory extends AccountDirectory, BoundEmailDirectory, LogDirectory, LoginAuditDirectory, PanelIdentityProvider
{
    public function recordLogin(Model $user, ?string $ip): void;

    public function saveVerifiedEmail(Model $user, string $email): void;

    public function saveAllowlist(Context $ctx, Model $user, array $ips): void;
}
