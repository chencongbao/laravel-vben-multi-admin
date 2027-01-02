<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class BatchStatus extends Input
{
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'list', 'max:50'],
            'ids.*' => [...self::ID, 'distinct:strict'],
            'active' => ['required', 'boolean:strict'],
        ];
    }
}
