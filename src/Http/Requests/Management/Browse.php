<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class Browse extends Input
{
    public function rules(): array
    {
        return ['id' => ['sometimes', 'required', 'integer', 'min:1'], 'page' => 'sometimes|integer|min:1|max:10000', 'q' => ['sometimes', 'nullable', 'string', 'max:48', 'regex:/^[\pL\pN ._@-]*$/uD']];
    }
}
