<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AuditSink;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models\Logs\PanelActivity;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Locales;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelContext;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Activitylog\ActivityLogger;
use Spatie\Activitylog\Contracts\Activity;

final class ActivityLogService extends ActivityLogger
{
    // Never resolve a causer from another guard or use the host's activity table.
    protected function getActivity(): PanelActivity
    {
        $this->activity ??= (new PanelActivity)->setConnection(DB::getDefaultConnection());
        if (! $this->activity instanceof PanelActivity) {
            throw new RuntimeException('Invalid audit model');
        }

        return $this->activity;
    }

    public function record(array $event, array $details, int $start, int $status, string $reason): void
    {
        $context = app()->bound('request') ? request()->attributes->get(PanelContext::class) : null;
        $actor = $context?->actor;
        if (($context && $event['panel'] !== $context->id)
            || ($actor && (($event['account'] ?? null) !== $actor->account || ($event['subject'] ?? null) !== $actor->subject))) {
            throw new Denied('invalid_activity_scope');
        }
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
        $row['log_name'] = LogChannel::forEvent($event['endpoint'])->value;
        $row['description'] = Operation::describe($row, $details, app(Locales::class)->fallback());
        $mirror = app()->bound(AuditSink::class);
        if (! $mirror && app()->isProduction()) {
            throw new RuntimeException('Missing audit sink');
        }
        if ($mirror) {
            app(AuditSink::class)->append($row + ['phase' => $status === 200 ? 'prepared' : 'denied']);
        }
        $this->getActivity()->forceFill(array_diff_key($row, array_flip(['event', 'description', 'log_name', 'details'])));
        $activity = $this->useLog($row['log_name'])->event($row['event'])->withProperties($details)->log($row['description']);
        if (! $activity instanceof PanelActivity || ! $activity->wasRecentlyCreated) {
            throw new RuntimeException('Activity write failed');
        }
        if ($status === 403 || $status === 429) {
            event('multi-admin.security-alert', [$event['trace'], $event['panel'], $reason]);
        }
    }
}
