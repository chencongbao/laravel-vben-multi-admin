<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management\Forms;

final class EditMenu extends Input
{
    public function rules(): array
    {
        return ['id' => 'required|string|max:150', 'label' => self::LABEL, 'active' => 'required|boolean:strict', 'position' => 'required|integer:strict|min:0|max:9999'];
    }
}
