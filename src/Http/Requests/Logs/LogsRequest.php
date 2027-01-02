<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Logs;

use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\EndpointRequest;
use Chencongbao\LaravelVbenMultiAdmin\Query\ListQuery;
use Chencongbao\LaravelVbenMultiAdmin\Statistics\ListStatistics;

final class LogsRequest extends EndpointRequest
{
    private const LOG = ListStatistics::RULE + self::PAGE + ['id' => ['sometimes', 'required', 'integer', 'min:1']] + ListQuery::RULES + [
        'root_only' => 'sometimes|in:1',
        'source' => ['sometimes', 'string', 'regex:/^[a-z][a-z0-9-]{0,47}$/D'],
        'method' => 'sometimes|in:GET,POST',
        'username' => ['sometimes', 'required', 'string', 'max:128', 'regex:/^[^\pC]+$/uD'],
        'ip' => 'sometimes|ip',
        'start_time' => 'required_with:end_time|date_format:Y-m-d H:i:s',
        'end_time' => 'required_with:start_time|date_format:Y-m-d H:i:s|after_or_equal:start_time',
        'endpoint' => ['sometimes', 'string', 'max:150', 'regex:~^[a-zA-Z0-9_./-]+$~D'],
        'trace' => 'sometimes|uuid', 'account' => 'sometimes|string|max:100', 'result' => 'sometimes|in:success,denied,error,pending', 'days' => 'sometimes|integer|in:1,7,30'];

    protected const RULES = [
        'blacklist/read' => self::PAGE + [
            'id' => 'sometimes|integer|min:1', 'page_size' => 'sometimes|integer|in:10,20,50', 'type' => 'sometimes|in:auto,manual', 'panel_id' => 'sometimes|string|max:48', 'state' => 'sometimes|in:active,expired,released', 'ip' => 'sometimes|ip', 'operator_id' => 'sometimes|string|max:100', 'reason' => 'sometimes|string|max:160', 'from' => 'sometimes|date_format:Y-m-d', 'to' => 'sometimes|date_format:Y-m-d',
        ],
        'blacklist/block' => [
            'ip' => 'sometimes|required|ip', 'source' => 'sometimes|string|max:48', 'log_id' => 'sometimes|integer:strict|min:1', 'panels' => 'required|array|list|min:1|max:50', 'panels.*' => 'required|string|max:48|distinct:strict', 'until' => 'nullable|date_format:Y-m-d H:i:s', 'reason' => 'required|string|max:160', 'remark' => 'nullable|string|max:255',
        ],
        'blacklist/release' => ['ids' => 'required|array|list|size:1', 'ids.*' => 'integer:strict|min:1', 'reason' => 'required|string|max:160'],
        'blacklist/batch' => ['ids' => 'required|array|list|max:50', 'ids.*' => 'integer:strict|min:1|distinct:strict', 'reason' => 'required|string|max:160'],
        'logs/login' => self::LOG + ['full_ip' => 'sometimes|in:1'],
        'logs/operation' => self::LOG,
    ];
}
