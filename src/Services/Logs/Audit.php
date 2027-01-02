<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

final class Audit
{
    public static function record(array $event, array $details, int $start, int $status, string $reason): void
    {
        app(ActivityLogService::class)->record($event, $details, $start, $status, $reason);
    }
}
