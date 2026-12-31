<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management\Forms;

final class CreateUser extends Input
{
    public function rules(): array
    {
        return ['username' => ['required', 'string', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9_.-]{2,47}$/D'], 'label' => self::LABEL, 'password' => ['required', 'string', 'min:14', 'max:64', 'ascii']];
    }
}
