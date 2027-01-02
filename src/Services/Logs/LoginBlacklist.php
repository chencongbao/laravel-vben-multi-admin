<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Logs\LogsRequest;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models\Logs\PanelActivity;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginAllowlist;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Devices;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\LoginProtectionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LoginBlacklist
{
    private const TABLE = 'vma_login_blacklists';

    public const PERMISSIONS = ['read', 'ip', 'block', 'release', 'batch'];

    public static function ip(string $value): string
    {
        if (! filter_var($value, FILTER_VALIDATE_IP)) {
            throw new Denied('invalid_fields', 422);
        }
        $bytes = inet_pton($value);
        if (strlen($bytes) === 16 && substr($bytes, 0, 12) === str_repeat(chr(0), 10).chr(255).chr(255)) {
            $bytes = substr($bytes, 12);
        }

        return inet_ntop($bytes);
    }

    private static function active($query)
    {
        return $query->whereNull('released_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')));
    }

    // Only visible login rows, before masking. Never compare masked network strings.
    public static function annotate(iterable $rows, string $source, ?string $clientIp, bool $root, bool $canBlock): void
    {
        $current = filter_var($clientIp, FILTER_VALIDATE_IP) ? self::ip($clientIp) : null;
        $groups = [];
        foreach ($rows as $row) {
            if ($row->endpoint === 'login' && filter_var($row->ip, FILTER_VALIDATE_IP)) {
                $groups[self::ip($row->ip)][] = $row;
            }
        }
        if (! $groups) {
            return;
        }
        $records = self::active(DB::table(self::TABLE)->whereIn('ip', array_keys($groups))
            ->whereIn('panel_id', [$source, '*']))
            ->orderByRaw("CASE WHEN type = 'manual' THEN 0 ELSE 1 END")
            ->orderByDesc('id')->get(['ip', 'panel_id', 'type', 'reason', 'expires_at']);
        $active = [];
        foreach ($records as $record) {
            $active[$record->ip] ??= $record;
        }
        foreach ($groups as $ip => $matches) {
            $record = $active[$ip] ?? null;
            foreach ($matches as $row) {
                $row->can_block = $canBlock && $current !== null && $ip !== $current && ! $record;
                if ($record) {
                    $row->ip_block = ['type' => $record->type];
                    // Global block details belong to the super administrator.
                    if ($root || $record->panel_id === $source) {
                        $row->ip_block += ['reason' => $record->reason, 'expires_at' => $record->expires_at];
                    }
                }
            }
        }
    }

    public static function blocked(string $panel, string $ip): bool
    {
        return self::active(DB::table(self::TABLE)->where('ip', self::ip($ip))->whereIn('panel_id', [$panel, '*']))->exists();
    }

    public static function manuallyBlocked(string $panel, string $ip): bool
    {
        return self::active(DB::table(self::TABLE)->where('ip', self::ip($ip))
            ->whereIn('panel_id', [$panel, '*'])->where('type', 'manual'))->exists();
    }

    public static function exempt(string $panel, string $ip, mixed $entries): bool
    {
        return is_array($entries) && $entries !== [] && LoginAllowlist::allows($entries, $ip)
            && LoginProtectionService::policy($panel)['allowlist_exempt'];
    }

    public static function failed(array $event, string $reason): void
    {
        $failures = ['invalid_account', 'invalid_or_used_otp'];
        if (($event['auto_block_exempt'] ?? false) || ! in_array($reason, $failures, true)) {
            return;
        }
        $panel = $event['panel'];
        $ip = self::ip($event['ip']);
        if (! LoginProtectionService::policy($panel)['enabled']) {
            return;
        }
        DB::transaction(function () use ($panel, $ip, $failures) {
            Catalog::lock(hash('sha256', 'login-blacklist'));
            $policy = LoginProtectionService::policy($panel);
            if (! $policy['enabled'] || self::blocked($panel, $ip)) {
                return;
            }
            $past = DB::table(self::TABLE)->where('ip', $ip)->whereIn('panel_id', [$panel, '*']);
            $last = (clone $past)->latest('id')->first();
            $events = DB::table('vma_events')->where(['panel' => $panel, 'ip' => $ip, 'endpoint' => 'login'])->where('auto_block_exempt', false)->whereIn('reason', $failures)
                ->where('id', '>', $policy['since_event'])->where('created_at', '>=', now('UTC')->subMinutes($policy['minutes']));
            if ($last) {
                $events->where('created_at', '>', $last->released_at ?? $last->expires_at);
            }
            if ($events->count() < $policy['threshold']) {
                return;
            }
            $level = $past->where(['panel_id' => $panel, 'type' => 'auto'])->where('blocked_at', '>=', now('UTC')->subDays(30))->count();
            $minutes = $policy['durations'][min(2, $level)];
            $row = ['panel_id' => $panel, 'ip' => $ip, 'type' => 'auto', 'reason' => 'login_failure_limit', 'blocked_at' => now('UTC')->toDateTimeString(), 'expires_at' => $minutes ? now('UTC')->addMinutes($minutes)->toDateTimeString() : null];
            $id = DB::table(self::TABLE)->insertGetId($row);
            self::record($panel, $ip, $id, 'auto', [], $row);
        });
    }

    private static function record(string $panel, string $ip, int $id, string $verb, array $before, array $after, ?array $event = null, ?string $note = null): void
    {
        $event ??= ['panel' => $panel, 'method' => 'POST', 'ip' => $ip];
        $event['trace'] = (string) Str::uuid();
        $event['endpoint'] = 'blacklist/'.$verb;
        Audit::record($event, ['target' => $id, 'target_panel' => $panel, 'before' => $before, 'after' => $after, 'reason' => $note], hrtime(true), 200, 'ok');
    }

    public static function emergency(string $panel, string $ip): int
    {
        return DB::transaction(function () use ($panel, $ip) {
            Catalog::lock(hash('sha256', 'login-blacklist'));
            $rows = self::active(DB::table(self::TABLE)->where(['panel_id' => $panel, 'ip' => self::ip($ip)]))->get();
            foreach ($rows as $row) {
                $values = ['released_at' => now('UTC')->toDateTimeString(), 'released_by' => 'console', 'release_reason' => 'console'];
                DB::table(self::TABLE)->where(['id' => $row->id, 'panel_id' => $row->panel_id])->update($values);
                self::record($panel, $row->ip, $row->id, 'emergency', (array) $row, $values, ['panel' => 'admin', 'method' => 'POST', 'ip' => '127.0.0.1']);
            }

            return $rows->count();
        });
    }

    public static function handle(LogAccess $viewer, array &$event, array &$details): array
    {
        $call = $viewer->call;
        $root = $viewer->root;
        $ctx = $call->access->context;
        $endpoint = $call->endpoint;
        $r = $call->request;
        $verb = basename($endpoint);
        $can = fn ($action) => in_array('admin.manage.blacklist.'.$action, $ctx->permissions, true);
        $event['permission'] = 'admin.manage.blacklist.'.$verb;
        if (! $can('read') || ! $can($verb)) {
            throw new Denied('missing_permission');
        }
        $allowed = $viewer->sources(LogChannel::Login);
        if (! $allowed) {
            throw new Denied('missing_permission');
        }
        $scopes = $root ? [...$allowed, '*'] : $allowed;
        $in = LogsRequest::check($r, $endpoint);
        if (isset($in['panel_id']) && ! in_array($in['panel_id'], $scopes, true)) {
            throw new Denied('missing_permission');
        }
        if ($verb === 'read') {
            return self::listing($viewer, $in, $scopes, $details);
        }
        Catalog::lock(hash('sha256', 'login-blacklist'));
        $details['reason'] = $in['reason'];
        if ($verb === 'block') {
            self::block($in, $scopes, $allowed, $root, $can('ip'), $ctx->account, $event, $details);
        } elseif (in_array($verb, ['batch', 'release'], true) && $can('release')) {
            self::release($in, $scopes, $ctx->account, $event, $details);
        } else {
            throw new Denied('missing_permission');
        }

        return ['ok' => true];
    }

    private static function listing(LogAccess $viewer, array $in, array $scopes, array &$details): array
    {
        $q = DB::table(self::TABLE)->whereIn('panel_id', $scopes);
        foreach (['id', 'panel_id', 'type', 'operator_id'] as $f) {
            if (isset($in[$f])) {
                $q->where($f, $in[$f]);
            }
        }
        if (isset($in['ip'])) {
            if (array_filter(isset($in['panel_id']) ? [$in['panel_id']] : $scopes, fn ($source) => ! $viewer->fullIp($source))) {
                throw new Denied('missing_permission');
            }
            $q->where('ip', self::ip($in['ip']));
        }
        if (isset($in['reason'])) {
            $q->where('reason', $in['reason']);
        }
        if (isset($in['from'])) {
            $q->where('blocked_at', '>=', $in['from']);
        }
        if (isset($in['to'])) {
            $q->where('blocked_at', '<=', $in['to'].' 23:59:59');
        }
        match ($in['state'] ?? '') {
            'active' => self::active($q),'released' => $q->whereNotNull('released_at'),
            'expired' => $q->whereNull('released_at')->where('expires_at', '<=', now('UTC')),default => null
        };
        $total = (clone $q)->count();
        $items = $q->orderByDesc('id')->forPage((int) ($in['page'] ?? 1), (int) ($in['page_size'] ?? 20))->get();
        foreach ($items as $item) {
            $item->state = $item->released_at ? 'released' : ($item->expires_at && $item->expires_at <= now('UTC')->toDateTimeString() ? 'expired' : 'active');
            if (! $viewer->fullIp($item->panel_id)) {
                $item->ip = Devices::mask($item->ip);
            }
            unset($item->source_log_id);
        }
        $details['count'] = $items->count();

        return compact('items', 'total');
    }

    private static function block(array $in, array $scopes, array $allowed, bool $root, bool $canEnterIp, string $account, array $event, array &$details): void
    {
        $targets = $in['panels'];
        if (array_diff($targets, $scopes) || (in_array('*', $targets, true) && count($targets) > 1)) {
            throw new Denied('missing_permission');
        }
        if (isset($in['log_id'])) {
            if (! in_array($in['source'] ?? null, $allowed, true) || isset($in['ip'])) {
                throw new Denied('missing_permission');
            }
            $row = PanelActivity::query()->visibleToViewer($in['source'], $root, false)->where('endpoint', 'login')->whereKey($in['log_id'])->first();
            if (! $row) {
                throw new Denied('missing_permission');
            }
            $ip = self::ip($row->ip);
        } else {
            if (! $canEnterIp || ! isset($in['ip'])) {
                throw new Denied('missing_permission');
            }
            $ip = self::ip($in['ip']);
        }
        if ($ip === self::ip($event['ip'])) {
            throw new Denied('self_block', 422);
        }
        $until = $in['until'] ?? null;
        if ($until !== null && $until <= now('UTC')->toDateTimeString()) {
            throw new Denied('invalid_fields', 422);
        }
        foreach ($targets as $key) {
            $q = DB::table(self::TABLE)->where('ip', $ip);
            if ($key !== '*') {
                $q->whereIn('panel_id', [$key, '*']);
            }
            if (self::active($q->where('type', 'manual'))->exists()) {
                throw new Denied('already_blocked', 409);
            }
        }
        foreach ($targets as $key) {
            $row = ['ip' => $ip, 'panel_id' => $key, 'type' => 'manual', 'operator_id' => $account, 'source_log_id' => $in['log_id'] ?? null, 'blocked_at' => now('UTC')->toDateTimeString(), 'expires_at' => $until, 'reason' => $in['reason'], 'remark' => $in['remark'] ?? null];
            $id = DB::table(self::TABLE)->insertGetId($row);
            self::record($key, $ip, $id, 'created', [], $row, $event, $in['reason']);
        }
        $details['count'] = count($targets);
    }

    private static function release(array $in, array $scopes, string $account, array $event, array &$details): void
    {
        $ids = $in['ids'];
        $rows = self::active(DB::table(self::TABLE)->whereIn('panel_id', $scopes)->whereIn('id', $ids))->orderBy('id')->lockForUpdate()->get();
        if ($rows->count() !== count($ids)) {
            throw new Denied('missing_permission');
        }
        foreach ($rows as $row) {
            $values = ['released_at' => now('UTC')->toDateTimeString(), 'released_by' => $account, 'release_reason' => $in['reason']];
            DB::table(self::TABLE)->where(['id' => $row->id, 'panel_id' => $row->panel_id])->update($values);
            self::record($row->panel_id, $row->ip, $row->id, 'released', (array) $row, $values, $event, $in['reason']);
        }
        $details['count'] = count($ids);
    }
}
