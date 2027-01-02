<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class EditUser extends Input
{
    public function rules(): array
    {
        return ['login_white_ip.*' => 'required|string|max:49|distinct:strict', 'login_white_ip' => 'sometimes|array|list|max:64', 'id' => self::ID, 'label' => self::LABEL, 'active' => 'required|boolean:strict'];
    }
}
