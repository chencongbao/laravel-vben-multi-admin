<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Policies;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class BusinessPolicy
{
    /** @return class-string<Model> */
    abstract public function model(): string;

    abstract public function allows(Context $actor, string $action, ?Model $record): bool;

    public function restrict(Builder $query, Context $actor): void {}

    public function accountOnly(): bool
    {
        return true;
    }
}
