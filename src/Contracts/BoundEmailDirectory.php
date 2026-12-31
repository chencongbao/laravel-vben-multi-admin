<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Contracts;

use Illuminate\Database\Eloquent\Model;

interface BoundEmailDirectory extends RecoveryDirectory
{
    // Lock the active account in the specified user type; the package checks subject and binding.
    public function recoveryById(string $id, int $type): ?Model;
}
