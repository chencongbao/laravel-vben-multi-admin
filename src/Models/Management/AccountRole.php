<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Management;

use Illuminate\Database\Eloquent\Model;

final class AccountRole extends Model
{
    protected $table = 'vma_role_users';

    public $timestamps = false;

    public function activityConfig(): array
    {
        return ['fields' => self::AUDIT_FIELDS, 'relations' => ['roles' => ['model' => Role::class, 'display' => 'label']]];
    }

    public const AUDIT_FIELDS = ['roles'];
}
