<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Contracts;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

// Implement on the host IdentityProvider. Use the same connection as RBAC.
interface AccountDirectory
{
    // Must restrict BOTH subject and panel in SQL, including inactive members.
    // Project id, username, label, active, protected. Numeric, immutable IDs.
    public function members(Context $context): Builder;

    // The host creates the account and exactly one matching extension atomically.
    public function enroll(Context $context, string $username, string $label, #[\SensitiveParameter] string $password): Model;

    public function updateMember(Context $context, Model $account, string $label, bool $active): void;
}
