<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Settings\SettingsRequest;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models\Settings\LoginProtection;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Security\SecurityProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LoginProtectionService
{
    public static function policy(string $panel): array
    {
        $p = LoginProtection::query()->toBase()->where('panel_id', $panel)->first();

        return $p ? ['bind_ip' => (bool) $p->bind_ip, 'single_session' => (bool) $p->single_session, 'enabled' => (bool) $p->enabled, 'allowlist_exempt' => (bool) $p->allowlist_exempt, 'threshold' => $p->threshold, 'minutes' => $p->minutes, 'durations' => json_decode($p->durations, true), 'revision' => $p->revision, 'since_event' => $p->since_event] :
            (app(Registry::class)->all()[$panel]['security']['protection'] ?? SecurityProfile::PROTECTION) + ['bind_ip' => false, 'single_session' => false, 'revision' => 0, 'since_event' => 0];
    }

    private static function combined(string $id, ?array $protection = null): array
    {
        $panel = app(Registry::class)->get($id);
        $policy = LoginPolicy::read($panel);

        return array_diff_key($protection ?? self::policy($id), ['since_event' => true]) + [
            'require_totp' => $policy['require_totp'], 'policy_version' => $policy['version'], 'mandatory' => $panel['require_totp'],
        ];
    }

    public static function handle(Request $request, Context $ctx, array $panel, string $endpoint, array &$event, array &$details): array
    {
        if (! ($details['super_admin'] ?? false) || $ctx->panel !== 'admin' || $panel['user_type'] !== 1 ||
            ! in_array('admin.manage.settings.read', $ctx->permissions, true)) {
            throw new Denied('missing_permission');
        }
        $input = SettingsRequest::check($request, $endpoint);
        $readable = array_filter(array_keys($panel['log_sources']), static fn ($id) => in_array("admin.manage.protection.$id.read", $ctx->permissions, true));
        if ($request->hasHeader('X-VMA-Target')) {
            $readable = array_intersect($readable, [$request->header('X-VMA-Target')]);
        }
        if (! $readable) {
            throw new Denied('missing_permission');
        }
        if ($endpoint === 'manage/protection/read') {
            $policies = [];
            foreach ($readable as $id) {
                $policies[$id] = self::combined($id);
            }
            $details['count'] = count($policies);

            return compact('policies');
        }

        $key = $input['panel_id'];
        if (! in_array($key, $readable, true)) {
            throw new Denied('missing_permission');
        }
        $event['permission'] = "admin.manage.protection.$key.edit";
        if (! in_array($event['permission'], $ctx->permissions, true)) {
            throw new Denied('missing_permission');
        }
        Catalog::lock(hash('sha256', 'login-blacklist'));
        if (isset($input['reason'])) {
            $details['reason'] = $input['reason'];
        }
        $old = self::policy($key);
        if ($old['revision'] !== $input['revision']) {
            throw new Denied('stale_form', 409);
        }
        $before = self::combined($key, $old);
        if (isset($input['require_totp'])) {
            $admin = app(Registry::class)->get('admin');
            if (($admin['security_subject'] ?? $admin['super_admin_subject'] ?? null) !== $ctx->subject) {
                throw new Denied('missing_permission');
            }
            if (! in_array('admin.manage.security.edit', $ctx->permissions, true) || ($before['mandatory'] && ! $input['require_totp'])) {
                throw new Denied('missing_permission');
            }
            if ($before['policy_version'] !== $input['policy_version']) {
                throw new Denied('stale_policy', 409);
            }
            if ($before['require_totp'] !== $input['require_totp']) {
                LoginPolicy::setRequired($key, $input['require_totp'], $input['policy_version']);
            }
        }
        $values = ['bind_ip' => $input['bind_ip'] ?? $old['bind_ip'], 'single_session' => $input['single_session'] ?? $old['single_session'], 'enabled' => $input['enabled'], 'allowlist_exempt' => $input['allowlist_exempt'] ?? $old['allowlist_exempt'], 'threshold' => $input['threshold'], 'minutes' => $input['minutes'], 'durations' => json_encode($input['durations']), 'revision' => $old['revision'] + 1, 'since_event' => DB::table('vma_events')->max('id') ?? 0];
        if ($values['enabled'] === $old['enabled'] && $values['allowlist_exempt'] === $old['allowlist_exempt'] && $values['threshold'] === $old['threshold'] && $values['minutes'] === $old['minutes'] && $input['durations'] === $old['durations']) {
            $values['since_event'] = $old['since_event'];
        }
        LoginProtection::query()->toBase()->updateOrInsert(['panel_id' => $key], $values);
        $details['target_panel'] = $key;
        $details['before'] = $before;
        $details['after'] = self::combined($key);

        return $details['after'];
    }
}
