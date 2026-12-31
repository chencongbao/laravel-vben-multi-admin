<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Contracts;

use Illuminate\Database\Eloquent\Model;

interface RecoveryDirectory extends IdentityProvider
{
    // Resolve one verified address within this user type, locking the row in the gateway transaction.
    public function recoveryAccount(string $email, int $type): ?Model;

    // Update the local password hash on the same DB connection. Throw on failure.
    public function replacePassword(Model $account, #[\SensitiveParameter] string $password): void;
}
