<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Security;

use Carbon\CarbonImmutable;
use Chencongbao\LaravelVbenMultiAdmin\Query\ListQuery;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\LogDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Illuminate\Support\Facades\DB;

final class Logs
{
    public static function read(string $source, string $endpoint, array $input, array &$details, IdentityProvider $identity, int $userType, bool $canExport = false): array
    {
        $days = (int) ($input['days'] ?? 7);
        $page = (int) ($input['page'] ?? 1);
        $size = (int) ($input['page_size'] ?? 20);
        $ids = ListQuery::exportIds($input, $canExport, $details);
        $now = CarbonImmutable::now('UTC');
        $start = $now->subDays($days);
        $end = $now;
        if (isset($input['start_time'])) {
            $start = CarbonImmutable::parse($input['start_time'], 'UTC');
            $end = CarbonImmutable::parse($input['end_time'], 'UTC');
            if (isset($input['days']) || $end > $now->endOfDay() || $end > $start->addDays(30)) {
                throw new Denied('invalid_log_range', 422);
            }
        }
        $query = DB::table('vma_events')->where('panel', $source)
            ->whereIn('endpoint', ['login', 'logout'], 'and', $endpoint === 'logs/operation');
        if (! isset($input['trace']) || isset($input['days']) || isset($input['start_time'])) {
            $query->whereBetween('created_at', [$start, $end]);
        }
        $name = 'vma_events.username';
        if ($identity instanceof LogDirectory) {
            $boundary = DB::table('vma_events')->where(['panel' => $source, 'endpoint' => 'local/account-migration'])->max('id') ?? 0;
            $query->leftJoinSub($identity->logAccounts($userType), 'actors', function ($join) use ($boundary) {
                $join->where('vma_events.id', '>', $boundary);
                $join->on('actors.actor_id', '=', 'vma_events.account')->on('actors.actor_subject', '=', 'vma_events.subject')->whereNull('vma_events.username');
            });
            $name = 'COALESCE(vma_events.username, actors.actor_name)';
        }
        if (isset($input['username'])) {
            $query->whereRaw($name.' = ?', [$input['username']]);
        }
        if (isset($input['account'])) {
            $query->where(fn ($q) => $q->where('account', $input['account'])->orWhere('target_account', $input['account']));
        }
        if (isset($input['endpoint'])) {
            $text = str_replace('_', '!_', $input['endpoint']);
            $query->where(fn ($q) => $q->whereRaw("endpoint LIKE ? ESCAPE '!'", ["%$text%"])->orWhereRaw("permission LIKE ? ESCAPE '!'", ["%$text%"]));
        }
        foreach (['trace', 'method', 'ip'] as $field) {
            if (isset($input[$field])) {
                $query->where($field, $input[$field]);
            }
        }
        match ($input['result'] ?? '') {
            'success' => $query->where('status', 200)->where('reason','!=','otp_required'),
            'pending' => $query->where('reason','otp_required'),
            'denied' => $query->whereBetween('status', [400, 499]),
            'error' => $query->where('status', '>=', 500),
            default => null
        };
        if ($ids) {
            $query->whereIn('trace', $ids);
        }
        $total = (clone $query)->count();
        $items = $query->orderByDesc('id')->forPage($ids ? 1 : $page, $size)->get([DB::raw($name.' as username'), DB::raw('CASE WHEN vma_events.username IS NULL AND '.$name.' IS NOT NULL THEN 1 ELSE 0 END AS historical_name'), 'target_account', 'panel', 'scope', 'trace', 'created_at', 'account', 'endpoint', 'method', 'permission', 'ip', 'reason', 'duration_ms', 'status', 'details'])
            ->map(function ($row) use ($input) {
                $data = json_decode($row->details ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $row->historical_name = (bool) $row->historical_name;
                $row->organization = $row->scope ? substr($row->scope, 0, 12) : null;
                unset($row->details,$row->scope);
                $row->ip = Devices::mask($row->ip);
                if (isset($input['trace'])) {
                    $row->context = array_intersect_key($data, array_flip(['export', 'page_size', 'target_panel', 'log_source', 'session', 'target', 'target_account', 'roles', 'user_type', 'revision', 'count', 'page', 'total', 'resource', 'totp', 'revoked', 'scope']));
                }
                if (isset($input['trace'])) {
                    foreach (['before', 'after'] as $side) {
                        $value = $data[$side] ?? null;
                        if (is_array($value)) {
                            $row->context[$side] = array_is_list($value) ? array_values(array_filter($value, fn ($v) => is_int($v) || (is_string($v) && preg_match('~^[a-z0-9_./-]+$~D', $v)))) : array_intersect_key($value, array_flip(['active', 'position', 'created', 'totp', 'permission', 'code']));
                        } elseif (in_array($value, ['active', 'revoked'], true)) {
                            $row->context[$side] = $value;
                        }
                    }
                }

                return $row;
            })->all();
        if (isset($input['trace'])) {
            $details['target'] = $input['trace'];
        }
        $details += ['from' => $start->toIso8601String(), 'to' => $end->toIso8601String(), 'page' => $page, 'count' => count($items), 'total' => $total, 'filter_digest' => hash('sha256', json_encode($input, JSON_THROW_ON_ERROR))];

        if ($ids) {
            return ListQuery::project($items, $ids, 'trace', ['created_at', 'username', 'account', 'method', 'endpoint', 'status', 'reason', 'ip', 'duration_ms']);
        }
        return compact('items', 'total', 'page') + ['page_size' => $size, 'can_export' => $canExport];
    }
}
