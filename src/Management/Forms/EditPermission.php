<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management\Forms;

final class EditPermission extends Input
{
    public function rules(): array
    {
        return ['id' => 'required|string|max:100', 'label' => self::LABEL, 'active' => 'required|boolean:strict'];
    }
}
