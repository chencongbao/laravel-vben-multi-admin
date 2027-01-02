<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class CreateRole extends Input
{
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'regex:/^[a-z][a-z0-9_-]{1,47}$/D'], 'label' => self::LABEL];
    }
}
