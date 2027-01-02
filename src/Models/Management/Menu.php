<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Management;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class Menu extends Model
{
    protected $table = 'vma_menus';

    public const AUDIT_FIELDS = ['label', 'active', 'position', 'order'];

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'vma_role_menus')->withPivot('panel_id')->withTimestamps();
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'vma_permission_menus')->withPivot('panel_id')->withTimestamps();
    }
}
