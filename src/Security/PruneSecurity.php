<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Security;

use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

final class PruneSecurity extends Command
{
    protected $signature = 'multi-admin:prune-security';

    protected $description = 'Clear expired enrollment data and orphaned session metadata only';

    public function handle(): int
    {
        $start = hrtime(true);
        DB::transaction(function () use ($start) {
            DB::table('vma_mailboxes')->where('expires', '<=', now()->timestamp)->update(['pending' => null, 'digest' => null, 'expires' => null]);
            $expired = DB::table('vma_recovery')->where('expires', '<=', now()->timestamp)->delete();
            $pending = DB::table('vma_factors')->whereNotNull('pending')->where('deadline', '<=', now()->timestamp)
                ->update(['pending' => null, 'deadline' => null, 'pending_token' => null, 'challenge' => null]);
            $active = Sanctum::$personalAccessTokenModel::query()->select('id')->where('expires_at', '>', now());
            if ($ttl = config('sanctum.expiration')) {
                $active->where('created_at', '>', now()->subMinutes((int) $ttl));
            }
            $sessions = DB::table('vma_devices')->whereNotIn('token_id', $active)->delete();
            if ($pending || $sessions || $expired) {
                Audit::record(['trace' => (string) Str::uuid(), 'panel' => 'system', 'endpoint' => 'security/prune', 'method' => 'CLI'],
                    ['expired_recovery' => $expired, 'service' => 'multi-admin:prune-security', 'pending_count' => $pending, 'session_count' => $sessions], $start, 200, 'ok');
            }
        });

        return self::SUCCESS;
    }
}
