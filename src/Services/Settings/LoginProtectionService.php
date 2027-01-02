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

        return $p ? ['enabled' => (bool) $p->enabled, 'allowlist_exempt' => (bool) $p->allowlist_exempt, 'threshold' => $p->threshold, 'minutes' => $p->minutes, 'durations' => json_decode($p->durations, true), 'revision' => $p->revision, 'since_event' => $p->since_event] :
            (app(Registry::class)->all()[$panel]['security']['protection'] ?? SecurityProfile::PROTECTION) + ['revision' => 0, 'since_event' => 0];
    }

    public static function handle(Request $request, Context $ctx, array $panel, string $endpoint, array &$event, array &$details): array
    {
        if ($ctx->panel !== 'admin' || $panel['user_type'] !== 1 ||
            ! in_array('admin.manage.settings.read', $ctx->permissions, true)) {
            throw new Denied('missing_permission');
        }
        $input = SettingsRequest::check($request, $endpoint);
        $readable = array_filter(array_keys($panel['log_sources']), static fn ($id) => in_array("admin.manage.protection.$id.read", $ctx->permissions, true));
        if ($request->hasHeader('X-VMA-Target')) {
            $readable = array_intersect($readable, [$request->header('X-VMA-Target')]);
        }
        if (! ($details['super_admin'] ?? false)) {
            $readable = array_intersect($readable, [$ctx->panel]);
        }
        if (! $readable) {
            throw new Denied('missing_permission');
        }
        if ($endpoint === 'manage/protection/read') {
            $policies = [];
            foreach ($readable as $id) {
                $policies[$id] = array_diff_key(self::policy($id), ['since_event' => true]);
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
        $values = ['enabled' => $input['enabled'], 'allowlist_exempt' => $input['allowlist_exempt'] ?? $old['allowlist_exempt'], 'threshold' => $input['threshold'], 'minutes' => $input['minutes'], 'durations' => json_encode($input['durations']), 'revision' => $old['revision'] + 1, 'since_event' => DB::table('vma_events')->max('id') ?? 0];
        LoginProtection::query()->toBase()->updateOrInsert(['panel_id' => $key], $values);
        $details['target_panel'] = $key;
        $details['before'] = $old;
        $details['after'] = self::policy($key);

        return array_diff_key($details['after'], ['since_event' => true]);
    }
}
