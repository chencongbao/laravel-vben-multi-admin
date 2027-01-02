<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

use Carbon\CarbonImmutable;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\LogDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Logs\LogsRequest;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models\Logs\PanelActivity;
use Chencongbao\LaravelVbenMultiAdmin\Query\ListQuery;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\IdentityResolver;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Devices;
use Chencongbao\LaravelVbenMultiAdmin\Statistics\ListStatistics;
use Illuminate\Support\Facades\DB;

final class Logs
{
    public static function read(LogAccess $viewer, array &$event, array &$details): array
    {
        $call = $viewer->call;
        $context = $call->access->context;
        $endpoint = $call->endpoint;
        $channel = LogChannel::forQuery($endpoint);
        $input = LogsRequest::check($call->request, $endpoint);
        $source = $input['source'] ?? 'admin';
        $details['log_source'] = $source;
        $viewer->authorize($source, $channel, $event);
        if (isset($input['full_ip']) && (! $viewer->fullIp($source) || isset($input['export_ids']))) {
            throw new Denied('missing_permission');
        }
        if (isset($input['statistics'])) {
            $kind = $channel->value;
            ListStatistics::authorize($context, $kind, $input);
            $event['permission'] = 'admin.manage.'.$kind.'.'.($input['statistics'] === 'detail' ? 'analysis' : 'statistics');
        }

        $target = $call->registry->get($source);
        $directory = isset($target['auth']['provider']) ? app(IdentityResolver::class)->forPanel($target) : $call->identity;

        return self::query($source, $channel, $input, $details, $directory, $target['user_type'], $viewer, $context->permissions, $event['ip']);
    }

    private static function query(string $source, LogChannel $channel, array $input, array &$details, IdentityProvider $identity, int $userType, LogAccess $viewer, array $permissions, ?string $clientIp): array
    {
        $endpoint = 'logs/'.$channel->value;
        $superAdmin = $viewer->root;
        $canExport = $viewer->canExport($source, $channel);
        $ownOnly = isset($input['root_only']);
        if ($ownOnly && (! $superAdmin || $source !== 'admin')) {
            throw new Denied('missing_permission');
        }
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
        $query = PanelActivity::query()->visibleToViewer($source, $superAdmin, $ownOnly)->toBase()
            ->whereIn('endpoint', LogChannel::SESSION_ENDPOINTS, 'and', $channel === LogChannel::Operation);
        $history = clone $query;
        if (! isset($input['trace']) || isset($input['days']) || isset($input['start_time'])) {
            $query->whereBetween('created_at', [$start, $end]);
        }
        if (isset($input['id'])) {
            $query->where('vma_events.id', $input['id']);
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
            'success' => $query->where('status', 200)->where('reason', '!=', 'otp_required'),
            'pending' => $query->where('reason', 'otp_required'),
            'denied' => $query->whereBetween('status', [400, 499]),
            'error' => $query->where('status', '>=', 500),
            default => null
        };
        if ($ids) {
            $query->whereIn('trace', $ids);
        }
        if (isset($input['statistics'])) {
            $details['filter_digest'] = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));

            return ListStatistics::summarize($query, substr($endpoint, 5), $input['statistics'], $details);
        }
        $total = (clone $query)->count();
        $items = $query->orderByDesc('id')->forPage($ids ? 1 : $page, $size)->get(['vma_events.id', 'object_key', DB::raw($name.' as username'), DB::raw('CASE WHEN vma_events.username IS NULL AND '.$name.' IS NOT NULL THEN 1 ELSE 0 END AS historical_name'), 'target_account', 'panel', 'scope', 'trace', 'created_at', 'account', 'endpoint', 'method', 'permission', 'ip', 'reason', 'duration_ms', 'status', 'details']);
        if ($endpoint === 'logs/login' && ! $ids && ! isset($input['trace']) &&
            in_array('admin.manage.blacklist.read', $permissions, true)) {
            LoginBlacklist::annotate($items, $source, $clientIp, $superAdmin,
                in_array('admin.manage.blacklist.block', $permissions, true));
        }
        $items = $items->map(function ($row) use ($input, $history) {
            $data = json_decode($row->details ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $row->historical_name = (bool) $row->historical_name;
            $row->organization = $row->scope ? substr($row->scope, 0, 12) : null;
            $row->description = Operation::describe((array) $row, $data);
            $key = $row->object_key;
            unset($row->details,$row->scope,$row->object_key);
            if (! isset($input['full_ip'])) {
                $row->ip = Devices::mask($row->ip);
            }
            if (isset($input['trace'])) {
                $row->context = array_intersect_key($data, array_flip(['export', 'page_size', 'target_panel', 'log_source', 'session', 'target', 'target_account', 'roles', 'user_type', 'revision', 'count', 'page', 'total', 'resource', 'totp', 'revoked', 'scope']));
            }
            if (isset($input['trace'])) {
                $row->table_label = Operation::text($data['model_activity']['name'] ?? Operation::table($row->endpoint));
                $row->action_key = $data['action'] ?? str_replace('/', '.', $row->endpoint);
                $row->note = $data['note'] ?? null;
                $row->target_name = $data['target_name'] ?? null;
                $row->changes = Operation::changes((array) $row, $data);
                $row->timeline = $key ? (clone $history)->where('object_key', $key)->where('id', '<', $row->id)
                    ->where('created_at', '>=', CarbonImmutable::parse($row->created_at, 'UTC')->subDays(30))
                    ->where('created_at', '<=', $row->created_at)
                    ->orderByDesc('id')->limit(20)
                    ->get(['id', 'created_at', 'username', 'account', 'target_account', 'endpoint', 'reason', 'status', 'details', 'panel'])
                    ->map(fn ($past) => ['id' => $past->id, 'created_at' => $past->created_at, 'description' => Operation::describe((array) $past, json_decode($past->details ?? '{}', true))])->all() : [];
            }

            return $row;
        })->all();
        if (isset($input['trace'])) {
            $details['target'] = $input['trace'];
        }
        $details += ['from' => $start->toIso8601String(), 'to' => $end->toIso8601String(), 'page' => $page, 'count' => count($items), 'total' => $total, 'filter_digest' => hash('sha256', json_encode($input, JSON_THROW_ON_ERROR))];

        if ($ids) {
            return ListQuery::project($items, $ids, 'trace', ['created_at', 'username', 'account', 'description', 'method', 'endpoint', 'status', 'reason', 'ip', 'duration_ms']);
        }

        return compact('items', 'total', 'page') + ['page_size' => $size, 'can_export' => $canExport];
    }
}
