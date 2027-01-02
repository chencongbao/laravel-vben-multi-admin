<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Installation;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AuditSink;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\PanelIdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Frontend\Releases;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\IdentityResolver;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\PanelDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\PanelStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final readonly class PanelHealth
{
    public function __construct(private IdentityResolver $identities) {}

    public function issues(array $panel): array
    {
        $errors = [];
        if (! config('app.key')) {
            $errors[] = 'Missing APP_KEY';
        }
        if (app()->isProduction() && ! app()->bound(AuditSink::class)) {
            $errors[] = 'Production audit sink required';
        }
        if ($panel['login_captcha'] && ! extension_loaded('gd')) {
            $errors[] = 'Captcha requires GD';
        }
        if ($panel['id'] !== 'admin' && ($panel['user_type'] === 1 || $panel['management'])) {
            $errors[] = 'Reserved Admin identity or management flag';
        }
        try {
            $provider = $this->identities->forPanel($panel);
            if ($provider instanceof PanelDirectory && ! AdminSeeder::initialized($panel['super_admin_subject'] ?? '')) {
                $errors[] = 'Admin identities missing';
            }
            if (! $provider instanceof PanelIdentityProvider) {
                $errors[] = 'Scoped identity provider required';
            }
        } catch (Throwable) {
            $errors[] = 'Incompatible identity provider';
        }
        try {
            foreach (['personal_access_tokens', 'vma_events', 'vma_login_blacklists', 'vma_login_protection', 'vma_devices', 'vma_roles', 'vma_user_roles', 'vma_role_permissions'] as $table) {
                if (! Schema::hasTable($table)) {
                    $errors[] = "Missing $table";
                }
            }
            $id = $panel['id'];
            if ((int) DB::table('vma_panels')->where('panel_id', $id)->value('user_type') !== $panel['user_type']) {
                $errors[] = 'Catalog identity mismatch';
            }
            foreach (['permissions' => array_keys($panel['permissions']), 'menus' => array_column(PanelStore::menus($panel), 'path')] as $kind => $keys) {
                if (array_diff($keys, DB::table('vma_'.$kind)->where('panel_id', $id)->pluck('code')->all())) {
                    $errors[] = "Missing $kind. Run multi-admin:sync-catalog";
                }
            }
        } catch (Throwable) {
            $errors[] = 'Database or catalog unavailable';
        }
        try {
            (new Releases($panel))->verifyCurrent();
        } catch (Throwable) {
            $errors[] = 'Missing or damaged frontend release';
        }

        return $errors;
    }
}
