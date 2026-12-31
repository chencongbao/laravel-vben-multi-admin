<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Contracts;

use Illuminate\Database\Query\Builder;

interface LogDirectory
{
    // Legacy rows only. Project immutable ID, subject and username of the specified user type.
    public function logAccounts(int $type): Builder;
}
