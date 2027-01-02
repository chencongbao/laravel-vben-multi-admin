<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Management;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Role extends Model
{
    protected $table = 'vma_roles';

    public $timestamps = false;

    use LogsActivity;

    public const AUDIT_FIELDS = ['code', 'label', 'active', 'permissions', 'menus'];

    /**
     * @param  Builder<Role>  $query
     * @return Builder<Role>
     */
    public function scopeForContext(Builder $query, Context $context): Builder
    {
        return $query->where([
            $this->qualifyColumn('panel') => $context->panel,
            $this->qualifyColumn('subject') => $context->subject,
        ]);
    }
}
