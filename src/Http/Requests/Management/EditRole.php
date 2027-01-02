<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class EditRole extends Input
{
    public function rules(): array
    {
        return ['id' => self::ID, 'label' => self::LABEL, 'active' => 'required|boolean:strict'];
    }
}
