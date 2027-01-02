<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class EditEntry extends Input
{
    public function rules(): array
    {
        return ['id' => self::ID, 'label' => self::LABEL, 'active' => 'required|boolean:strict', 'position' => 'required|integer:strict|min:0|max:9999'];
    }
}
