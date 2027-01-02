<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http;

use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelConfiguration;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final readonly class PanelAccess
{
    private function __construct(
        public Context $context,
        public array $panel,
        public array $grants,
        public \Closure $canShow,
    ) {}

    public static function resolve(Registry $registry, VerifiedSession $session, Request $request, array $panel, string $endpoint, array $event, array &$details): self
    {
        $id = $panel['id'];
        $scope = $session->scope;
        $subject = $event['subject'];
        $superAdmin = $session->superAdmin;
        $managed = ($panel['management'] ?? false) === true;
        if ($managed) {

            if ((str_starts_with($endpoint, 'manage/') || str_starts_with($endpoint, 'business/')) && $request->isMethod('post')) {
                Catalog::lock($scope);
            }
            $details['revision'] = Catalog::revision($scope);
        }
        $panel = Catalog::resolve($panel, $scope);
        if ($id !== 'admin' && (isset($registry->all()['admin']) || $panel['user_type'] !== 1)) {
            foreach (['permissions', 'menus'] as $resource) {
                unset($panel['permissions']["manage.$resource.read"], $panel['permissions']["manage.$resource.edit"]);
            }
        }
        $panel['permissions'] = array_filter($panel['permissions'], static fn (string $key): bool => PanelConfiguration::allowsPermission($panel, $key), ARRAY_FILTER_USE_KEY);
        $registered = array_map(fn ($key) => $id.'.'.$key, array_keys($panel['permissions']));
        if ($superAdmin) {
            $details['roles'] = [];
            $granted = array_unique([...$registered, ...array_map(fn ($key) => $id.'.'.$key, $panel['delegable'] ?? [])]);
            $permissions = $registered;
        } else {
            $granted = DB::table('vma_roles as r')
                ->join('vma_user_roles as u', 'u.role_id', '=', 'r.id')
                ->join('vma_role_permissions as g', 'g.role_id', '=', 'r.id')
                ->where(['r.panel' => $id, 'r.subject' => $subject, 'r.active' => true, 'u.account' => $event['account']])
                ->get(['r.panel', 'r.subject', 'u.account', 'g.permission', 'r.id', 'r.menu_paths'])
                ->filter(fn ($grant) => $grant->panel === $id && $grant->subject === $subject && $grant->account === $event['account'])
                ->values();
            $restricted = $granted->whereNotNull('menu_paths')->pluck('id')->unique();
            $roleMenus = $restricted->isEmpty() ? collect() : DB::table('vma_role_menus')->where('panel_id', $id)->whereIn('role_id', $restricted)->get()->groupBy('role_id');
            $menuGrants = $granted->groupBy('permission');
            $details['roles'] = $granted->pluck('id')->unique()->values()->all();
            $granted = $granted->pluck('permission')->unique()->sort()->values()->all();
            $permissions = array_values(array_intersect($registered, $granted));
        }
        $canShow = static function (string $permission, string $path) use ($superAdmin, $id, $permissions, &$menuGrants, &$roleMenus): bool {
            $key = $id.'.'.$permission;
            if (! in_array($key, $permissions, true)) {
                return false;
            }

            return $superAdmin || $menuGrants->get($key)->contains(fn ($role) => $role->menu_paths === null
                || (in_array($path, json_decode($role->menu_paths, true, flags: JSON_THROW_ON_ERROR), true)
                    && $roleMenus->get($role->id, collect())->containsStrict('menu', $path)));
        };
        $context = new Context($id, $event['account'], $subject, $permissions);

        return new self($context, $panel, $granted, $canShow);
    }
}
