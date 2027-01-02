<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;

final readonly class LogAccess
{
    public bool $root;

    public function __construct(public PanelCall $call)
    {
        $panel = $call->access->panel;
        $ctx = $call->access->context;
        if ($ctx->panel !== 'admin' || $panel['id'] !== 'admin' || $panel['user_type'] !== 1 || ! $panel['management'] || ! $panel['modules']['logs']) {
            throw new Denied('admin_only');
        }
        $this->root = $call->session->superAdmin && $ctx->account === '1';
    }

    public function sources(LogChannel $channel): array
    {
        $keys = array_keys($this->call->access->panel['log_sources']);

        return array_values(array_filter($keys, fn ($key) => in_array("admin.audit.$key.".$channel->value, $this->call->access->context->permissions, true)));
    }

    public function authorize(string $source, LogChannel $channel, array &$event): void
    {
        if (! isset($this->call->access->panel['log_sources'][$source])) {
            throw new Denied('unknown_log_source', 422);
        }
        $event['permission'] = "admin.audit.$source.".$channel->value;
        if (! in_array($source, $this->sources($channel), true)) {
            throw new Denied('missing_permission');
        }
    }

    public function canExport(string $source, LogChannel $channel): bool
    {
        return $this->root && in_array($source, $this->sources($channel), true) &&
            ($this->call->registry->get($source)['security']['audit'][$channel->value.'_export'] ?? true);
    }

    public function fullIp(string $source): bool
    {
        if (! in_array('admin.manage.blacklist.ip', $this->call->access->context->permissions, true)) {
            return false;
        }
        if ($source === '*') {
            return $this->root;
        }

        return in_array($source, $this->sources(LogChannel::Login), true) && ($this->call->registry->get($source)['security']['audit']['full_ip'] ?? true);
    }
}
