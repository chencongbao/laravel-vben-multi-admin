<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class CreateUser extends Input
{
    public function rules(): array
    {
        return ['login_white_ip.*' => 'required|string|max:49|distinct:strict', 'login_white_ip' => 'sometimes|array|list|max:64', 'username' => ['required', 'string', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9_.-]{2,47}$/D'], 'label' => self::LABEL, 'password' => ['required', 'string', 'min:14', 'max:64', 'ascii']];
    }
}
