<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

final class UpdateSettings extends Input
{
    public function rules(): array
    {
        return ['welcome' => self::LABEL, 'page_size' => 'sometimes|integer:strict|in:10,20,50'];
    }
}
