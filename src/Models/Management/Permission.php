<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Management;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class Permission extends Model
{
    protected $table = 'vma_permissions';

    public const AUDIT_FIELDS = ['label', 'active', 'position'];

    /** @return BelongsToMany<Menu, $this> */
    public function menus(): BelongsToMany
    {
        return $this->belongsToMany(Menu::class, 'vma_permission_menus')->withPivot('panel_id')->withTimestamps();
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'vma_role_permissions')->withPivot('panel_id')->withTimestamps();
    }
}
