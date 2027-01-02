<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class EditMenu extends Input
{
    public function rules(): array
    {
        return ['order' => 'sometimes|array|list|min:2|max:200', 'order.*' => 'string|distinct:strict|max:150', 'id' => 'required|string|max:150', 'label' => ['required', 'string', 'max:64', 'regex:/^menu\.[a-zA-Z][a-zA-Z0-9_-]*$/D'], 'active' => 'required|boolean:strict', 'position' => 'required|integer:strict|min:0|max:9999'];
    }
}
