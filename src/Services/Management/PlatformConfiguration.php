<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PlatformConfiguration
{
    private const FUNCTIONS = ['menus', 'roles', 'permissions', 'settings'];

    private static function authorized(PanelCall $call): bool
    {
        return $call->access->context->panel === 'admin' && $call->session->superAdmin
            && ! $call->session->factor->limited() && ($call->access->panel['management'] ?? false);
    }

    private static function functions(PanelCall $call, array $panel): array
    {
        return array_values(array_filter(self::FUNCTIONS, static fn (string $key) => ($panel['modules'][$key === 'settings' ? 'settings' : 'management'] ?? true)
            && in_array("admin.manage.$key.read", $call->access->context->permissions, true)));
    }

    private static function subjects(PanelCall $call, array $panel): array
    {
        $id = $panel['id'];
        if ($id === 'admin') {
            $subjects = [$call->access->context->subject];
        } else {
            $query = DB::table('vma_roles')->where('panel', $id)->select('subject');
            if (Schema::hasColumns('users', ['user_type', 'subject'])) {
                $query->union(DB::table('users')->where('user_type', $panel['user_type'])->select('subject'));
            }
            $subjects = $query->distinct()->orderBy('subject')->pluck('subject')->filter(static fn ($s) => is_string($s) && $s !== '')->all() ?: [$panel['security_subject'] ?? 'platform'];
        }
        $result = [];
        foreach ($subjects as $subject) {
            $result[Catalog::scope($id, $subject)] = $subject;
        }

        return $result;
    }

    public static function available(PanelCall $call): array
    {
        if (! self::authorized($call)) {
            return [];
        }
        $items = [];
        foreach ($call->registry->all() as $panel) {
            $functions = self::functions($call, $panel);
            if (! $functions) {
                continue;
            }
            $subjects = [];
            foreach (self::subjects($call, $panel) as $value => $label) {
                $subjects[] = compact('value', 'label');
            }
            $items[] = ['id' => $panel['id'], 'functions' => $functions, 'subjects' => $subjects, 'captcha' => (bool) ($panel['login_captcha'] ?? false)];
        }

        return $items;
    }

    // Keep the authenticated session, identity provider and audit actor on Admin.
    public static function scope(PanelCall $call, array &$details): PanelCall
    {
        $request = $call->request;
        $target = $request->header('X-VMA-Target');
        $scope = $request->header('X-VMA-Scope');
        if (count($request->headers->all('X-VMA-Target')) > 1 || count($request->headers->all('X-VMA-Scope')) > 1) {
            throw new Denied('invalid_target');
        }
        $registry = $call->registry->all();
        $actor = $call->access->context;
        $resource = str_starts_with($call->endpoint, 'manage/') ? explode('/', $call->endpoint)[1] : '';
        if ($resource === 'smtp' && isset($registry['admin']) && ($target !== 'admin' || $scope !== 'global')) {
            throw new Denied('missing_permission');
        }
        $restricted = in_array($resource, ['menus', 'permissions', 'roles'], true);
        if ($target === null && $scope === null) {
            if ($restricted && (isset($registry['admin']) || $call->access->panel['user_type'] !== 1) && ! self::authorized($call)) {
                throw new Denied('missing_permission');
            }

            return $call;
        }
        if (! self::authorized($call) || ! is_string($target) || ! isset($registry[$target]) ||
            ! in_array($resource, ['menus', 'permissions', 'roles', 'settings', 'security', 'brand', 'smtp', 'protection'], true)) {
            throw new Denied('missing_permission');
        }
        $panel = $registry[$target];
        if (! in_array($restricted ? $resource : 'settings', self::functions($call, $panel), true)) {
            throw new Denied('missing_permission');
        }
        if ($scope === 'global') {
            if ($target !== 'admin' || ! in_array($resource, ['settings', 'smtp'], true)) {
                throw new Denied('invalid_target');
            }
            $details['global_settings'] = true;

            return $call;
        }
        $details['target_panel'] = $target;
        if (in_array($resource, ['menus', 'permissions'], true)) {
            if ($request->input('target_panel') !== $target) {
                throw new Denied('invalid_target');
            }

            return $call;
        }
        if ($resource === 'security' && $scope === 'google' && in_array($call->endpoint, ['manage/security/read', 'manage/security/edit'], true)) {
            return $call;
        }
        if ($resource === 'security' && ! ($panel['login_captcha'] ?? false)) {
            throw new Denied('missing_permission');
        }
        if ($resource === 'protection') {
            if ($call->endpoint === 'manage/protection/edit' && $request->json('panel_id') !== $target) {
                throw new Denied('invalid_target');
            }

            return $call;
        }
        $subjects = self::subjects($call, $panel);
        if (! is_string($scope) || ! isset($subjects[$scope])) {
            throw new Denied('invalid_target');
        }
        if ($target === 'admin') {
            return $call;
        }
        if ($call->endpoint === 'manage/roles/logs') {
            throw new Denied('missing_permission');
        }
        $subject = $subjects[$scope];
        if ($resource === 'security') {
            $panel['security_subject'] ??= $subject;
            $subject = $panel['security_subject'];
        } elseif ($resource === 'brand') {
            $subject = $panel['brand_subject'] ?? $subject;
        }
        $scope = Catalog::scope($target, $subject);
        if ($request->isMethod('post')) {
            Catalog::lock($scope);
        }
        $details['revision'] = Catalog::revision($scope);
        $panel = Catalog::resolve($panel, $scope);
        $panel['management'] = true;
        $permissions = [];
        foreach ($actor->permissions as $key) {
            if (str_starts_with($key, 'admin.manage.'.$resource.'.') || in_array($key, ['admin.manage.settings.read', 'admin.manage.menus.read', 'admin.manage.permissions.read'], true)) {
                $permissions[] = $target.substr($key, 5);
            }
        }
        $context = new Context($target, $actor->account, $subject, $permissions);

        return new PanelCall($request, $call->endpoint, $call->session, $call->access->forPlatform($context, $panel), $call->registry, $call->identity);
    }
}
