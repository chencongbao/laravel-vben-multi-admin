<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\Foundation\Contracts\ClientIpResolver;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\SessionProtection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

final class Devices
{
    public static function mask(?string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return substr($ip, 0, strrpos($ip, '.')).'.*';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return implode(':', array_map('dechex', array_slice(unpack('n*', inet_pton($ip)), 0, 3))).':*';
        }

        return '—';
    }

    public function __construct(private string $scope, private string $account, private Model $token) {}

    public function register(Request $r, int $revision): string
    {
        $ua = (string) $r->userAgent();
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',str_contains($ua, 'iPhone') => 'iOS',str_contains($ua, 'Windows') => 'Windows',str_contains($ua, 'Mac') => 'macOS',str_contains($ua, 'Linux') => 'Linux',default => '其他'
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',str_contains($ua, 'Chrome/') => 'Chrome',str_contains($ua, 'Firefox/') => 'Firefox',str_contains($ua, 'Safari/') => 'Safari',default => '客户端'
        };
        $id = (string) Str::uuid();
        Models\Management\Device::query()->toBase()->insert(['id' => $id, 'scope' => $this->scope, 'account' => $this->account, 'token_id' => $this->token->getKey(),
            'ip_digest' => SessionProtection::digest(app(ClientIpResolver::class)->resolve($r)->ip), 'factor_revision' => $revision, 'client' => $os.' · '.$browser, 'network' => self::mask(app(ClientIpResolver::class)->resolve($r)->ip), 'started' => now()->utc(), 'seen' => now()->utc()]);

        return $id;
    }

    public function check(int $revision, string $panel, string $ip, array &$details): bool
    {
        $q = Models\Management\Device::query()->toBase()->where(['scope' => $this->scope, 'account' => $this->account, 'token_id' => $this->token->getKey(), 'factor_revision' => $revision]);
        $row = (clone $q)->select('*')->selectSub(DB::table('vma_login_protection')->select('bind_ip')->where('panel_id', $panel), 'bind_ip')->first();
        if (! $row || $row->account !== $this->account) {
            throw new Denied('unrecognized_device', 401);
        }
        $details['session'] = $row->id;
        if ($row->bind_ip && ! hash_equals((string) $row->ip_digest, SessionProtection::digest($ip))) {
            $this->token->delete();
            $q->delete();

            return false;
        }
        $q->where('seen', '<', now()->utc()->subMinute())->update(['seen' => now()->utc()]);

        return true;
    }

    public function handle(string $endpoint, array $input, bool $all, bool $revokeOthers, array &$details): array
    {
        $table = $this->token->getTable();
        $query = DB::table('vma_devices as d')->join($table.' as t', 'd.token_id', '=', 't.id')
            ->where('d.scope', $this->scope)->where('t.expires_at', '>', now());
        if ($ttl = config('sanctum.expiration')) {
            $query->where('t.created_at', '>', now()->subMinutes((int) $ttl));
        }
        if (! $all) {
            $query->where('d.account', $this->account);
        }
        if ($endpoint === 'devices') {
            if (isset($input['id'])) {
                $query->where('d.id', $input['id']);
            }
            $page = (int) ($input['page'] ?? 1);
            $total = (clone $query)->count();
            $items = $query->orderByDesc('d.seen')->orderBy('d.id')->forPage($page, 20)
                ->get(['d.id', 'd.account', 'd.client', 'd.network', 'd.started', 'd.seen', 'd.token_id'])
                ->map(fn ($d) => ['id' => $d->id, 'account' => $d->account, 'client' => $d->client, 'network' => $d->network, 'started' => $d->started, 'seen' => $d->seen,
                    'current' => $d->token_id == $this->token->getKey(), 'revocable' => $d->account === $this->account || $revokeOthers])->all();
            $details += ['count' => count($items), 'page' => $page, 'total' => $total, 'scope' => $all ? 'subject' : 'own'];

            return compact('items', 'total');
        }
        $details['target'] = $input['id'];
        $row = $query->where('d.id', $input['id'])->lockForUpdate()->first(['d.account', 'd.token_id']);
        if (! $row || ($row->account !== $this->account && ! $revokeOthers)) {
            throw new Denied('device_unavailable');
        }
        if ($row->token_id == $this->token->getKey()) {
            throw new Denied('use_logout', 409);
        }
        $details += ['target_account' => $row->account, 'reason' => $input['reason'], 'before' => 'active', 'after' => 'revoked'];
        if (Sanctum::$personalAccessTokenModel::whereKey($row->token_id)->delete() !== 1) {
            throw new Denied('device_unavailable');
        }
        Models\Management\Device::query()->toBase()->where('id', $input['id'])->delete();

        return ['ok' => true];
    }
}
