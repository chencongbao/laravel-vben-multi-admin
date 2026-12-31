<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Security;

use Illuminate\Support\Facades\DB;

final class Logs
{
    public static function read(string $scope, string $endpoint, array $input, array &$details): array
    {
        $days = (int) ($input['days'] ?? 7);
        $page = (int) ($input['page'] ?? 1);
        $query = DB::table('vma_events')->where('scope', $scope)
            ->where('created_at', '>=', now()->utc()->subDays($days))
            ->whereIn('endpoint', ['login', 'logout'], 'and', $endpoint === 'logs/operation');
        foreach (['account', 'trace'] as $field) {
            if (isset($input[$field])) {
                $query->where($field, $input[$field]);
            }
        }
        match ($input['result'] ?? '') {
            'success' => $query->where('status', 200),
            'denied' => $query->whereBetween('status', [400, 499]),
            'error' => $query->where('status', '>=', 500),
            default => null
        };
        $total = (clone $query)->count();
        $items = $query->orderByDesc('id')->forPage($page, 20)->get(['trace', 'created_at', 'account', 'endpoint', 'method', 'permission', 'ip', 'reason', 'duration_ms', 'status', 'details'])
            ->map(function ($row) use ($input) {
                $data = json_decode($row->details ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                unset($row->details);
                $row->ip = Devices::mask($row->ip);
                if (isset($input['trace'])) {
                    $row->context = array_intersect_key($data, array_flip(['session', 'target', 'target_account', 'roles', 'user_type', 'revision', 'count', 'page', 'total', 'resource', 'totp', 'revoked', 'scope']));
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
        $details += ['days' => $days, 'page' => $page, 'count' => count($items), 'total' => $total, 'filter_digest' => hash('sha256', json_encode($input,JSON_THROW_ON_ERROR))];

        return compact('items','total');
    }
}
