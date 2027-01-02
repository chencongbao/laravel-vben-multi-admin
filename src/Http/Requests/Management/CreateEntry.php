<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class CreateEntry extends Input
{
    public function rules(): array
    {
        return ['category' => 'required|regex:/^[a-z][a-z0-9_]{0,31}$/D|string', 'code' => 'required|regex:/^[a-z][a-z0-9_]{0,31}$/D|string', 'label' => self::LABEL, 'active' => 'required|boolean:strict', 'position' => 'required|integer:strict|min:0|max:9999'];
    }
}
