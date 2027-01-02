<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\Audit;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LoginBlacklist;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\LoginProtectionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SessionProtection
{
    public static function digest(string $ip): string
    {
        return hash_hmac('sha256', LoginBlacklist::ip($ip), config('app.key'));
    }

    private static function receipt(string $panel, string $digest): string
    {
        return 'vma:replaced:'.hash('sha256', $panel.':'.$digest);
    }

    public static function replaced(string $panel, #[\SensitiveParameter] string $bearer): bool
    {
        $secret = explode('|', $bearer, 2)[1] ?? $bearer;

        return Cache::has(self::receipt($panel, hash('sha256', $secret)));
    }

    // The account's factor row is locked by the login pipeline until commit.
    public static function replaceOthers(Model $user, Model $current, string $scope, array $event, array &$details): void
    {
        $panel = $event['panel'];
        if (! LoginProtectionService::policy($panel)['single_session']) {
            return;
        }
        $tokens = AccountTokens::query($user)->where('name', 'multi-admin:'.$panel)
            ->whereKeyNot($current->getKey())->lockForUpdate()->get();
        $details['revoked'] = count($tokens);
        foreach ($tokens as $token) {
            $device = DB::table('vma_devices')->where('token_id', $token->getKey())->where('scope', $scope)->where('account', $event['account']);
            $row = $device->first();
            $token->delete();
            $device->delete();
            $key = self::receipt($panel, $token->getAttribute('token'));
            DB::afterCommit(static fn () => Cache::put($key, true, 86400));
            Audit::record(['endpoint' => 'devices/revoke', 'trace' => (string) Str::uuid()] + $event,
                ['session' => $row?->id, 'device' => $row?->client, 'super_admin' => $details['super_admin']], hrtime(true), 200, 'session_replaced');
        }
    }
}
