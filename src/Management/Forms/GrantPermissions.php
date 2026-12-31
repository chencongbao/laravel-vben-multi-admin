<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management\Forms;

final class GrantPermissions extends Input
{
    public function rules(): array
    {
        return ['id' => self::ID, 'permissions' => 'present|array|list|max:100', 'permissions.*' => 'string|max:100|distinct:strict'];
    }
}
