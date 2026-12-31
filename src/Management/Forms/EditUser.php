<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management\Forms;

final class EditUser extends Input
{
    public function rules(): array
    {
        return ['id' => self::ID, 'label' => self::LABEL, 'active' => 'required|boolean:strict'];
    }
}
