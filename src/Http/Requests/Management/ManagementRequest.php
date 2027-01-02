<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\EndpointRequest;

final class ManagementRequest extends EndpointRequest
{
    protected const RULES = [
        'devices' => self::PAGE + ['id' => 'sometimes|required|uuid'],
        'devices/revoke' => ['id' => 'required|uuid', 'reason' => 'required|string|in:lost,unused,unknown'],
    ];
}
