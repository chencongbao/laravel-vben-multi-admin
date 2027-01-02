<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class RoleMenus extends Input
{
    public function rules(): array
    {
        return ['id' => self::ID, 'menus' => 'present|array|list|max:100', 'menus.*' => 'string|max:150|distinct:strict'];
    }
}
