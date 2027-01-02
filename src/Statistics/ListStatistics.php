<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Statistics;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;

final class ListStatistics
{
    public const RULE = ['statistics' => 'sometimes|required|string|in:basic,detail'];

    private const METRICS = [
        'users' => ['total', 'enabled', 'disabled', 'verified', 'restricted', 'recent'],
        'roles' => ['total', 'enabled', 'disabled', 'managed', 'fixed', 'assigned'],
        'login' => ['total', 'success', 'denied', 'pending', 'errors', 'rate', 'actors', 'networks'],
        'operation' => ['total', 'success', 'denied', 'errors', 'rate', 'actors', 'average', 'maximum'],
    ];

    public static function authorize(Context $ctx, string $kind, array $input): void
    {
        if (! isset(self::METRICS[$kind]) || isset($input['export_ids'])) {
            throw new Denied('invalid_fields', 422);
        }
        $prefix = $ctx->panel.'.manage.'.$kind.'.';
        if (! in_array($prefix.'statistics', $ctx->permissions, true) ||
            ($input['statistics'] === 'detail' && ! in_array($prefix.'analysis', $ctx->permissions, true))) {
            throw new Denied('missing_permission');
        }
    }

    public static function fields(Context $ctx, string $kind, bool $summary = false): array
    {
        self::authorize($ctx, $kind, ['statistics' => 'basic']);

        return $summary ? self::METRICS[$kind] : [...self::METRICS[$kind], 'compact', 'two', 'three', 'four', 'distribution', 'breakdown', 'trend'];
    }

    // Only accept a scoped, filtered builder. Group keys and expressions are server-owned.
    public static function summarize($query, string $kind, string $mode, array &$audit, bool $formal = false): array
    {
        $detail = $mode === 'detail';
        $audit['action'] = 'statistics/'.$kind.'/'.$mode;
        $sql = ['total' => 'COUNT(*)'];
        $groups = [];
        if (in_array($kind, ['users', 'roles'], true)) {
            $state = $formal ? 'status' : 'active';
            $sql['enabled'] = "SUM(CASE WHEN $state = 1 THEN 1 ELSE 0 END)";
            if ($kind === 'roles') {
                $sql['managed'] = 'SUM(CASE WHEN managed = 1 THEN 1 ELSE 0 END)';
                $sql['assigned'] = 'SUM(CASE WHEN EXISTS (SELECT 1 FROM vma_user_roles ur WHERE ur.role_id = vma_roles.id) THEN 1 ELSE 0 END)';
                if ($detail) {
                    $groups['members'] = (clone $query)->selectRaw('code as label, (SELECT COUNT(*) FROM vma_user_roles ur WHERE ur.role_id = vma_roles.id) as amount')
                        ->orderByDesc('amount')->orderBy('label')->limit(8)->get();
                }
            } elseif ($formal) {
                $sql['verified'] = 'COUNT(email_verified_at)';
                $sql['restricted'] = "SUM(CASE WHEN login_white_ip IS NOT NULL AND login_white_ip <> '[]' THEN 1 ELSE 0 END)";
                $sql['recent'] = 'SUM(CASE WHEN last_login_at >= ? THEN 1 ELSE 0 END)';
                if ($detail) {
                    $groups['created'] = self::daily((clone $query)->where('created_at', '>=', now('UTC')->subDays(29)->startOfDay()));
                }
            }
        } else {
            $sql += [
                'success' => "SUM(CASE WHEN status = 200 AND reason <> 'otp_required' THEN 1 ELSE 0 END)",
                'denied' => "SUM(CASE WHEN status BETWEEN 400 AND 499 AND reason <> 'otp_required' THEN 1 ELSE 0 END)",
                'pending' => "SUM(CASE WHEN reason = 'otp_required' THEN 1 ELSE 0 END)",
                'errors' => 'SUM(CASE WHEN status >= 500 THEN 1 ELSE 0 END)',
                'actors' => 'COUNT(DISTINCT vma_events.account)',
            ];
            $sql += $kind === 'login' ? ['networks' => 'COUNT(DISTINCT ip)'] : ['average' => 'AVG(duration_ms)', 'maximum' => 'MAX(duration_ms)'];
            if ($detail) {
                $groups['daily'] = self::daily($query);
                $field = $kind === 'login' ? 'status' : 'endpoint';
                $groups[$kind === 'login' ? 'http' : 'requests'] = (clone $query)->selectRaw("$field as label, COUNT(*) as amount")
                    ->groupBy($field)->orderByDesc('amount')->orderBy('label')->limit(8)->get();
            }
        }
        $select = [];
        foreach ($sql as $key => $expr) {
            $select[] = $expr.' AS '.$query->getGrammar()->wrap($key);
        }
        $raw = (array) (clone $query)->selectRaw(implode(',', $select), $formal ? [now('UTC')->subDays(7)] : [])->first();
        $metrics = array_map(fn ($v) => round((float) $v, 2), $raw);
        $total = (int) $metrics['total'];
        $audit['count'] = $total;
        if (isset($metrics['enabled'])) {
            $metrics['disabled'] = $total - $metrics['enabled'];
        }
        if (isset($metrics['managed'])) {
            $metrics['fixed'] = $total - $metrics['managed'];
        }
        if (isset($metrics['success'])) {
            $metrics['rate'] = $total ? round(100 * $metrics['success'] / $total, 2) : null;
        }

        $ordered = [];
        foreach (self::METRICS[$kind] as $key) {
            if (array_key_exists($key, $metrics)) {
                $ordered[$key] = $metrics[$key];
            }
        }

        return ['metrics' => $ordered, 'groups' => $groups];
    }

    private static function daily($query)
    {
        return (clone $query)->selectRaw('DATE(created_at) as label, COUNT(*) as amount')->groupByRaw('DATE(created_at)')->orderBy('label')->limit(31)->get();
    }
}
