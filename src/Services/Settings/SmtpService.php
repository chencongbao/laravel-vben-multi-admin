<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Settings\SettingsRequest;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Messages;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\Factors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SmtpService
{
    public static function handle(Request $request, Context $ctx, IdentityProvider $identity, Factors $factor, string $endpoint, array &$event, array &$details): array
    {
        [, $resource,$action] = explode('/', $endpoint);
        $global = ($details['global_settings'] ?? false) === true;
        $scope = $global ? PanelMailer::globalScope() : Catalog::scope($ctx->panel, $ctx->subject);
        if ($global && $request->isMethod('post')) {
            Catalog::lock($scope);
        }
        $can = fn ($key) => in_array($ctx->panel.'.manage.'.$key, $ctx->permissions, true);
        $event['permission'] = $ctx->panel.'.manage.smtp.'.$action;
        if (! $can('settings.read') || ! $can('smtp.read') || ! $can('smtp.'.$action)) {
            throw new Denied('missing_permission');
        }
        $data = SettingsRequest::check($request, $endpoint);
        $config = PanelMailer::config($scope);
        $version = hash('sha256', json_encode([$resource, $scope, $ctx, Catalog::revision($scope)], JSON_THROW_ON_ERROR));
        if ($action === 'read') {
            $details['count'] = 1;

            return ['version' => $version, 'enabled' => $config['enabled'] ?? false, 'settings' => $config ? array_diff_key($config, ['secret' => 1]) : null];
        }
        if (! hash_equals($version, $data['version'])) {
            throw new Denied('stale_form', 409);
        }
        $details['target'] = $ctx->account;
        if (isset($data['reason'])) {
            $details['reason'] = $data['reason'];
        }
        if ($action === 'edit') {
            if (isset($data['password'])) {
                MailGuard::reauthenticate($scope, $ctx, $factor, $identity, $data);
            }
            $data['enabled'] = true;
            $details['before'] = array_intersect_key($config ?? [], array_flip(['port', 'enabled']));
            $details['after'] = array_intersect_key($data, array_flip(['port', 'enabled']));
            $details['changed'] = array_values(array_filter(['host', 'username', 'from', 'name'], fn ($field) => ($config[$field] ?? null) !== $data[$field]));
            PanelMailer::save($scope, $data);
            $details['enabled'] = $data['enabled'];
            $details['credential_changed'] = ! empty($data['secret']);
        } else {
            if (! $config) {
                throw new Denied('smtp_unavailable', 409);
            }
            MailGuard::throttle($scope, $ctx, $data['email']);
            $title = Messages::get('testTitle');
            $body = Messages::get('testBody');
            $delivery = fn () => app(PanelMailer::class)->send($config, $data['email'], $title, $body);
        }
        DB::table('vma_revisions')->where('scope', $scope)->increment('revision');

        return ['ok' => true, 'delivery' => $delivery ?? null];
    }
}
