<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\EndpointRequest;

final class ReleaseRequest extends EndpointRequest
{
    private const SWITCH_VERSION = self::RECHECK + [
        'target' => ['required', 'string', 'regex:/^[a-z][a-z0-9-]{0,47}$/D'],
        'version' => ['required', 'string', 'regex:/^\d{14}-[a-f0-9]{10}$/D'],
        'revision' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
    ];

    protected const RULES = [
        'manage/panels/read' => [],
        'manage/panels/publish' => self::SWITCH_VERSION,
        'manage/panels/rollback' => self::SWITCH_VERSION,
    ];
}
