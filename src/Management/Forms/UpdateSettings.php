<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management\Forms;

final class UpdateSettings extends Input
{
    public function rules(): array
    {
        return ['welcome' => self::LABEL, 'page_size' => 'required|integer:strict|in:10,20,50'];
    }
}
