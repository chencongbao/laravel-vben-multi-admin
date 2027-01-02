<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Management;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property string $organization_id */
final class AdminUser extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::panelClass());
    }
}
