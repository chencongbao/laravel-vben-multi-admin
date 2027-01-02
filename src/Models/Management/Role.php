<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Management;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class Role extends Model
{
    public const SUPER_ADMIN = 'super_admin';

    public const ADMIN = 'admin';

    protected $table = 'vma_roles';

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

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'vma_role_permissions')->withPivot('panel_id')->withTimestamps();
    }

    /** @return BelongsToMany<Menu, $this> */
    public function menus(): BelongsToMany
    {
        return $this->belongsToMany(Menu::class, 'vma_role_menus')->withPivot('panel_id')->withTimestamps();
    }
}
