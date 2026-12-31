<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management\Forms;

use Chencongbao\LaravelVbenMultiAdmin\Query\ListQuery;

final class ListBrowse extends Input
{
    public function rules(): array
    {
        return (new Browse)->rules() + ListQuery::RULES + ['active' => 'sometimes|required|integer|in:0,1'];
    }
}
