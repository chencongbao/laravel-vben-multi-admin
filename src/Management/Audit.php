<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AuditSink;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class Audit
{
    public static function record(array $event, array $details, int $start, int $status, string $reason): void
    {
        if (isset($event['subject'])) {
            $event['scope'] = Catalog::scope($event['panel'], $event['subject']);
        }
        if ($event['endpoint'] === 'login' && ! isset($event['account']) && isset($details['target_account'])) {
            $event['target_account'] = $details['target_account'];
        }
        if (isset($event['username'])) {
            $event['username'] = mb_substr(preg_replace('/\pC/u', '', (string) $event['username']), 0, 128);
        }
        $row = $event + ['status' => $status, 'reason' => $reason, 'created_at' => now()->utc(),
            'details' => json_encode($details, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'duration_ms' => (int) ((hrtime(true) - $start) / 1000000)];
        $mirror = app()->bound(AuditSink::class);
        if (! $mirror && app()->isProduction()) {
            throw new RuntimeException('Missing audit sink');
        }
        if ($mirror) {
            app(AuditSink::class)->append($row + ['phase' => $status === 200 ? 'prepared' : 'denied']);
        }
        DB::table('vma_events')->insert($row);
        if ($status === 403 || $status === 429) {
            event('multi-admin.security-alert', [$event['trace'], $event['panel'], $reason]);
        }
    }
}
