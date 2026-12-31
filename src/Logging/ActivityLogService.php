<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Logging;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AuditSink;
use Chencongbao\LaravelVbenMultiAdmin\Management\Catalog;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Activitylog\ActivityLogger;
use Spatie\Activitylog\Contracts\Activity;

final class ActivityLogService extends ActivityLogger
{
    // Never resolve a causer from another guard or use the host's activity table.
    protected function getActivity(): Activity
    {
        return $this->activity ??= (new PanelActivity)->setConnection(DB::getDefaultConnection());
    }

    public function record(array $event, array $details, int $start, int $status, string $reason): void
    {
        $this->activity = null;
        if (isset($event['subject'])) {
            $event['scope'] = Catalog::scope($event['panel'], $event['subject']);
        }
        if (($event['endpoint'] === 'login' || str_starts_with($event['endpoint'], 'password/')) && ! isset($event['account']) && isset($details['target_account'])) {
            $event['target_account'] = $details['target_account'];
        }
        if (isset($event['username'])) {
            $event['username'] = mb_substr(preg_replace('/\pC/u', '', (string) $event['username']), 0, 128);
        }
        $details = Operation::sanitize($event['endpoint'], $details);
        $row = $event + ['status' => $status, 'reason' => $reason, 'created_at' => now()->utc(),
            'details' => json_encode($details, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'duration_ms' => (int) ((hrtime(true) - $start) / 1000000)];
        $row['object_key'] = Operation::objectKey($row, $details);
        $row['event'] = str_replace('/', '.', $event['endpoint']);
        $row['log_name'] = in_array($event['endpoint'], ['login', 'logout'], true) ? 'login' : 'operation';
        $row['description'] = Operation::describe($row, $details, 'zh-CN');
        $mirror = app()->bound(AuditSink::class);
        if (! $mirror && app()->isProduction()) {
            throw new RuntimeException('Missing audit sink');
        }
        if ($mirror) {
            app(AuditSink::class)->append($row + ['phase' => $status === 200 ? 'prepared' : 'denied']);
        }
        $this->getActivity()->forceFill(array_diff_key($row, array_flip(['event', 'description', 'log_name', 'details'])));
        $activity = $this->useLog($row['log_name'])->event($row['event'])->withProperties($details)->log($row['description']);
        if (! $activity?->wasRecentlyCreated) {
            throw new RuntimeException('Activity write failed');
        }
        if ($status === 403 || $status === 429) {
            event('multi-admin.security-alert', [$event['trace'], $event['panel'], $reason]);
        }
    }
}
