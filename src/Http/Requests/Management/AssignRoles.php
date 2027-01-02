<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class AssignRoles extends Input
{
    public function rules(): array
    {
        return ['id' => self::ID, 'roles' => 'present|array|list|max:50', 'roles.*' => 'integer:strict|min:1|distinct'];
    }
}
