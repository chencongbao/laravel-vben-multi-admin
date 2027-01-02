<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;

final class LogEndpoint
{
    public function handle(PanelCall $call, array &$event, array &$details): array
    {
        $access = new LogAccess($call);
        $result = match ($call->endpoint) {
            'logs/login','logs/operation' => Logs::read($access, $event, $details),
            'blacklist/read','blacklist/block','blacklist/release','blacklist/batch' => LoginBlacklist::handle($access, $event, $details),
            default => throw new Denied('unregistered', 404),
        };

        return [200, 'ok', $result];
    }
}
