<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

interface IdentityProvider
{
    // Only return a verified account after all required login challenges.
    public function authenticate(string $username, #[\SensitiveParameter] string $password): (Model&Authenticatable)|null;

    // Fail closed on disabled accounts, missing/duplicate extensions or inactive subjects.
    public function activeSubject(Model $account): ?string;
}
