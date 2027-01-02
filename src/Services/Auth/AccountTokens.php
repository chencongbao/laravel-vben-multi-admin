<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

final class AccountTokens
{
    public static function query(Model $account): MorphMany
    {
        if (! method_exists($account, 'tokens')) {
            throw new Denied('invalid_account', 401);
        }

        return $account->tokens();
    }
}
