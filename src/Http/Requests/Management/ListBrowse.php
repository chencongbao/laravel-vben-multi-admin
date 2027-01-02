<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

use Chencongbao\LaravelVbenMultiAdmin\Query\ListQuery;
use Chencongbao\LaravelVbenMultiAdmin\Statistics\ListStatistics;

final class ListBrowse extends Input
{
    public function rules(): array
    {
        return ListStatistics::RULE + (new Browse)->rules() + ListQuery::RULES + ['active' => 'sometimes|required|integer|in:0,1'];
    }
}
