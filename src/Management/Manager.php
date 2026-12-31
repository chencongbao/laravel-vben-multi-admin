<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management;

use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\AccountDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelLabels;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Query\ListQuery;
use Chencongbao\LaravelVbenMultiAdmin\Security\MailCenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class Manager
{
    private const FORMS = [
        'settings/edit' => Forms\UpdateSettings::class,
        'dictionary/create' => Forms\CreateEntry::class,
        'dictionary/edit' => Forms\EditEntry::class,
        'roles/logs' => Forms\GrantPermissions::class, 'roles/menus' => Forms\RoleMenus::class,
        'users/create' => Forms\CreateUser::class, 'users/edit' => Forms\EditUser::class,
        'users/assign' => Forms\AssignRoles::class, 'roles/create' => Forms\CreateRole::class,
        'roles/edit' => Forms\EditRole::class, 'roles/grant' => Forms\GrantPermissions::class,
        'permissions/edit' => Forms\EditPermission::class, 'menus/edit' => Forms\EditMenu::class,
    ];

    private string $scope;

    private string $version;

    private array $ordinary;

    private array $meta = [];

    private ?string $remote = null;

    public function __construct(private Context $ctx, private array $panel, private ?AccountDirectory $directory, array $rawGrants, private bool $superAdmin = false)
    {
        $this->scope = Catalog::scope($ctx->panel, $ctx->subject);
        $this->ordinary = array_values(array_filter($panel['delegable'] ?? [], fn ($key) => in_array($ctx->panel.'.'.$key, $rawGrants, true)));
        if ($this->superAdmin) {
            $this->ordinary = array_values(array_filter(array_keys($panel['catalog']['permissions']), fn ($k) => ! str_starts_with($k, 'audit.')));
        }
        $this->version = hash('sha256', json_encode([$this->scope, $ctx->account, Catalog::revision($this->scope), $panel['catalog'], $ctx->permissions, $this->ordinary], JSON_THROW_ON_ERROR));
    }

    private function can(string $key): bool
    {
        return in_array($this->ctx->panel.'.manage.'.$key, $this->ctx->permissions, true);
    }

    public function run(Request $r, string $endpoint, array &$event, array &$details): array
    {
        $operation = substr($endpoint, 7);
        [$resource,$verb] = explode('/', $operation);
        $event['permission'] = $this->ctx->panel.'.manage.'.$resource.'.'.$verb;
        $this->meta = &$details;
        $this->meta['resource'] = $resource;
        if (! $this->can($resource.'.read') || ($operation === 'roles/logs' ? ! $this->superAdmin : ! $this->can($resource.'.'.$verb))) {
            throw new Denied('missing_permission');
        }
        if ($resource === 'users' && ! $this->directory) {
            throw new Denied('directory_unavailable');
        }
        if (! RateLimiter::attempt('vma:'.$this->scope.':'.$this->ctx->account, 120, fn () => true, 60)) {
            throw new Denied('rate_limited', 429);
        }
        $ops = in_array($resource, ['settings', 'dictionary'], true) ? new Operations($this->ctx) : null;
        if ($ops) {
            $this->version = hash('sha256', $resource.':'.$this->version);
        }
        $form = $verb === 'read' ? ($ops ? Forms\Browse::class : Forms\ListBrowse::class) : self::FORMS[$operation];
        $catalog = in_array($resource, ['permissions', 'menus'], true);
        $targets = [];
        if ($catalog) {
            $registry = app(Registry::class)->all();
            if ($this->ctx->panel !== 'admin' && (isset($registry['admin']) || $this->panel['user_type'] !== 1)) {
                throw new Denied('missing_permission');
            }
            $targets = $this->superAdmin ? $registry : [$this->ctx->panel => $this->panel];
            $input = $r->isMethod('post') ? $r->json()->all() : $r->query->all();
            $key = array_key_exists('target_panel', $input) ? $input['target_panel'] : $this->ctx->panel;
            if (! is_string($key) || ! isset($targets[$key])) {
                throw new Denied('invalid_target');
            }
            $this->meta['target_panel'] = $key;
            if ($key !== $this->ctx->panel) {
                $this->remote = $key;
                $this->panel = Catalog::resolve($targets[$key], null);
            }
            $this->version = hash('sha256', json_encode([$this->version, $key, $resource, $this->panel['catalog']], JSON_THROW_ON_ERROR));
        }
        $data = (new $form)->checked($r, $catalog);
        if ($verb === 'read') {
            if ($ops) {
                $result = $ops->browse($resource, $data);
                $this->meta['count'] = count($result['items']);
                $this->meta['page'] = $data['page'] ?? 1;
                $this->meta['filtered'] = ($data['q'] ?? '') !== '';

                return $result + ['version' => $this->version];
            }

            $ids = ListQuery::exportIds($data, $this->superAdmin, $details);
            $result = $this->browse($resource, $data, $ids);
            if ($ids) {
                $fields = match ($resource) {
                    'users' => ['id', 'username', 'label', 'active'],
                    'roles' => ['id', 'code', 'label', 'active'],
                    'menus' => ['id', 'label', 'active', 'position', 'permission'],
                    'permissions' => ['id', 'label', 'active'],
                };
                $export = ListQuery::project($result['items'], $ids, 'id', $fields);
                $details['count'] = $export['total'];

                return $export;
            }
            $result['can_export'] = $this->superAdmin;
            $result['page_size'] = (int) ($data['page_size'] ?? 20);
            $result['page'] = (int) ($data['page'] ?? 1);
            if ($catalog) {
                $result['panels'] = array_values(array_map(fn ($p) => ['value' => $p['id'], 'label' => $p['name']], $targets));
                $result['target_panel'] = $key;
                $result['labels'] = PanelLabels::messages($this->panel, []);
            }

            return $result;
        }
        if ($resource === 'users' && $verb !== 'assign') {
            $model = $this->directory->members($this->ctx)->getModel();
            $this->meta['account_fields'] = $model::AUDIT_FIELDS ?? ['active','created'];
        }
        $target = $data['id'] ?? 'new';
        if (is_string($target) && ! preg_match('~^[a-z0-9_./-]{1,150}$~D', $target)) {
            throw new Denied('invalid_target', 422);
        }
        $this->meta['target'] = $target;
        $this->meta['reason'] = $data['reason'];
        if (! hash_equals($this->version, $data['version'])) {
            throw new Denied('stale_form', 409);
        }
        if ($ops) {
            $ops->write($operation, $data, $this->meta);
        } else {
            match ($resource) {
                'users' => $this->users($verb, $data),
                'roles' => $this->roles($verb, $data),
                'permissions','menus' => $this->settings($resource, $data)
            };
        }
        DB::table('vma_revisions')->where('scope', $this->scope)->increment('revision');

        return ['ok' => true];
    }

    private function roleQuery()
    {
        $query = Models\Role::query()->toBase()->where(['panel' => $this->ctx->panel, 'subject' => $this->ctx->subject]);
        if (DB::connection()->getDriverName() === 'mysql') {
            $query->whereRaw('CAST(panel AS BINARY) = CAST(? AS BINARY) AND CAST(subject AS BINARY) = CAST(? AS BINARY)', [$this->ctx->panel, $this->ctx->subject]);
        }

        return $query;
    }

    private function roleKeys(int $id): array
    {
        return DB::table('vma_role_permissions')->where('role_id', $id)->orderBy('permission')->pluck('permission')->all();
    }

    private function assigned(int $id): array
    {
        return $this->roleQuery()->join('vma_user_roles', 'role_id', '=', 'vma_roles.id')
            ->where('account', (string) $id)->orderBy('role_id')->pluck('role_id')->map(fn ($v) => (int) $v)->all();
    }

    private function manageable(object $role): bool
    {
        if (! $role->managed || $role->subject !== $this->ctx->subject || $role->panel !== $this->ctx->panel) {
            return false;
        }
        if (Models\AccountRole::query()->toBase()->where(['role_id' => $role->id, 'account' => $this->ctx->account])->exists()) {
            return false;
        }

        return ! array_diff($this->roleKeys($role->id), $this->superAdmin ? $this->logKeys() : [], array_map(fn ($key) => $this->ctx->panel.'.'.$key, $this->ordinary));
    }

    private function role(int $id): object
    {
        $row = $this->roleQuery()->where('id', $id)->lockForUpdate()->first();
        if (! $row || ! $this->manageable($row)) {
            throw new Denied('role_protected');
        }

        return $row;
    }

    private function roleView(object $row): array
    {
        $view = ['id' => (int) $row->id, 'code' => $row->code, 'label' => $row->label ?? $row->code, 'active' => (bool) $row->active, 'editable' => $this->manageable($row)];
        if ($this->can('menus.read')) {
            $view['menus'] = $row->menu_paths === null ? array_keys($this->panel['catalog']['menus']) : json_decode($row->menu_paths, true, flags: JSON_THROW_ON_ERROR);
        }
        if ($this->can('permissions.read')) {
            $view['permissions'] = $this->roleKeys($row->id);
        }

        return $view;
    }

    private function userView(object $row): array
    {
        $view = ['id' => (int) $row->id, 'username' => $row->username, 'label' => $row->label, 'active' => (bool) $row->active, 'editable' => isset($row->protected) && ! $row->protected && (string) $row->id !== $this->ctx->account];
        $view['super_admin'] = Catalog::isSuperAdmin($this->panel, $this->ctx->subject, $row);
        $view += MailCenter::status($this->scope, (string) $row->id);
        if ($this->can('roles.read')) {
            $view['roles'] = $this->assigned($row->id);
            $view['role_names'] = $this->roleQuery()->whereIn('id', $view['roles'])->get()->map(fn ($role) => $role->label ?? $role->code)->all();
        }

        return $view;
    }

    private function browse(string $resource, array $input, array $ids): array
    {
        $page = (int) ($input['page'] ?? 1);
        $q = trim($input['q'] ?? '');
        $size = (int) ($input['page_size'] ?? 20);
        $active = isset($input['active']) ? (bool) $input['active'] : null;
        $extra = [];
        if (in_array($resource, ['users', 'roles'], true)) {
            $users = $resource === 'users';
            $query = $users ? $this->directory->members($this->ctx) : $this->roleQuery();
            if (isset($input['id'])) {
                $query->where('id', $input['id']);
            }
            if ($active !== null) {
                $query->where('active', $active);
            }
            if ($ids) {
                if (array_filter($ids, fn ($id) => ! ctype_digit($id))) {
                    throw new Denied('invalid_fields', 422);
                }
                $query->whereIn('id', $ids);
            }
            if ($q !== '') {
                $like = '%'.str_replace('_', '!_', $q).'%';
                $field = $users ? 'username' : 'code';
                $query->where(fn ($sql) => $sql->whereRaw("$field LIKE ? ESCAPE '!'", [$like])->orWhereRaw("label LIKE ? ESCAPE '!'", [$like]));
            }
            $total = (clone $query)->count();
            $items = $query->orderBy('id')->forPage($ids ? 1 : $page, $size)->get()->map(fn ($row) => $users ? $this->userView($row) : $this->roleView($row))->all();
            if ($users && $this->can('users.assign') && $this->can('roles.read')) {
                $extra['choices'] = $this->roleQuery()->where(['active' => true, 'managed' => true])->orderBy('id')->limit(100)->get()
                    ->filter(fn ($r) => $this->manageable($r))->map(fn ($r) => ['value' => (int) $r->id, 'label' => $r->label ?? $r->code])->values()->all();
            }
            if (! $users && $this->superAdmin) {
                $extra['logChoices'] = [];
                foreach (Catalog::logGrants($this->panel['log_sources'] ?? []) as $key => $label) {
                    $extra['logChoices'][] = ['value' => $key, 'label' => $label];
                }
            }
            if (! $users && $this->can('roles.menus') && $this->can('menus.read')) {
                $extra['menuChoices'] = array_values(array_map(fn ($m) => ['group' => $m['group'], 'label' => $m['label'], 'value' => $m['id']], $this->panel['catalog']['menus']));
            }
            if (! $users && $this->can('roles.grant') && $this->can('permissions.read')) {
                $extra['choices'] = [];
                foreach ($this->ordinary as $key) {
                    if ($this->panel['catalog']['permissions'][$key]['active']) {
                        $extra['choices'][] = ['group' => PanelStore::group($key), 'value' => $key, 'label' => $this->panel['catalog']['permissions'][$key]['label']];
                    }
                }
            }
        } else {
            $items = $this->panel['catalog'][$resource];
            if (! $this->superAdmin && $resource === 'permissions') {
                $items = array_filter($items, fn ($item) => ! $item['reserved'] || in_array($this->ctx->panel.'.'.$item['id'], $this->ctx->permissions, true));
            }
            $size = max(count($items), 1);
            $items = array_filter($items, fn ($row) => (! isset($input['id']) || $row['id'] === $input['id']) && ($active === null || $active === $row['active']) && mb_stripos($row['id'].' '.$row['label'], $q) !== false);
            $total = count($items);
            $items = array_values(array_slice($items, ($page - 1) * $size, $size));
            foreach ($items as &$item) {
                $item['editable'] = ($resource === 'menus' && $item['id'] !== '_/access/menus') || ($resource === 'permissions' && ! $item['reserved'] && ($this->superAdmin || in_array($item['id'], $this->ordinary, true)));
            }
        }
        $this->meta += ['page' => $page, 'filter_digest' => $q !== '' ? hash('sha256', $q) : null, 'count' => count($items), 'total' => $total];

        return ['version' => $this->version, 'items' => $items, 'total' => $total] + $extra;
    }

    private function users(string $verb, array $data): void
    {
        if ($verb === 'create') {
            $row = $this->directory->enroll($this->ctx, $data['username'], $data['label'], $data['password']);
            if (! $row->wasRecentlyCreated || ! $this->directory->members($this->ctx)->whereKey($row->getKey())->exists()) {
                throw new Denied('invalid_enrollment');
            }
            $this->meta['target'] = $row->getKey();
            $this->meta['after'] = ['created' => true, 'username' => $row->username, 'label' => $row->label];

            return;
        }
        $row = $this->directory->members($this->ctx)->whereKey($data['id'])->lockForUpdate()->first();
        if (! $row || ! $this->userView($row)['editable']) {
            throw new Denied('member_protected');
        }
        $this->meta['target_name'] = $row->username;
        $current = $this->assigned($row->id);
        foreach ($current as $id) {
            $this->role($id);
        }
        if ($verb === 'edit') {
            $this->meta['before'] = ['active' => (bool) $row->active, 'label' => $row->label];
            $this->meta['after'] = ['active' => $data['active'], 'label' => $data['label']];
            $this->directory->updateMember($this->ctx, $row, $data['label'], $data['active']);
            if (! $data['active']) {
                $row->tokens()->delete();
            }

            return;
        }
        if (! $this->can('roles.read') || ! $row->active) {
            throw new Denied('assignment_denied');
        }
        foreach ($data['roles'] as $id) {
            $this->meta['checked_roles'][] = $id;
            $role = $this->role($id);
            if (! $role->active) {
                throw new Denied('inactive_role');
            }
        }
        $this->meta += ['before' => $current, 'after' => $data['roles']];
        Models\AccountRole::query()->toBase()->where('account', (string) $row->id)->whereIn('role_id', $current)->delete();
        foreach ($data['roles'] as $id) {
            Models\AccountRole::query()->toBase()->insert(['account' => (string) $row->id, 'role_id' => $id]);
        }
        $row->tokens()->delete();
    }

    private function logKeys(): array
    {
        return array_map(fn ($key) => 'admin.'.$key, array_keys(Catalog::logGrants($this->panel['log_sources'] ?? [])));
    }

    private function roles(string $verb, array $data): void
    {
        if ($verb === 'create') {
            if ($this->roleQuery()->where('code', $data['code'])->exists()) {
                throw new Denied('duplicate_role', 409);
            }
            $this->meta['target'] = Models\Role::query()->toBase()->insertGetId(['panel' => $this->ctx->panel, 'subject' => $this->ctx->subject, 'code' => $data['code'], 'label' => $data['label'], 'managed' => true]);
            $this->meta['after'] = ['code' => $data['code'], 'label' => $data['label']];

            return;
        }
        if ($verb === 'logs') {
            $row = $this->roleQuery()->where('id', $data['id'])->lockForUpdate()->first();
            if (! $this->superAdmin || ! $row || array_diff($data['permissions'], array_keys(Catalog::logGrants($this->panel['log_sources'] ?? [])))) {
                throw new Denied('log_grant_denied');
            }
            $this->meta['target_name'] = $row->label ?? $row->code;
            $keys = array_map(fn ($key) => 'admin.'.$key, $data['permissions']);
            $this->meta += ['before' => array_values(array_intersect($this->roleKeys($row->id), $this->logKeys())), 'after' => $keys];
            DB::table('vma_role_permissions')->where('role_id', $row->id)->whereIn('permission', $this->logKeys())->delete();
            foreach ($keys as $key) {
                DB::table('vma_role_permissions')->insert(['role_id' => $row->id, 'permission' => $key]);
            }

            return;
        }
        $row = $this->role($data['id']);
        $this->meta['target_name'] = $row->label ?? $row->code;
        if ($verb === 'edit') {
            $this->meta['before'] = ['label' => $row->label, 'active' => (bool) $row->active];
            $this->meta['after'] = ['label' => $data['label'], 'active' => $data['active']];
            $this->roleQuery()->where('id', $row->id)->update($this->meta['after']);

            return;
        }
        if ($verb === 'menus') {
            if (! $this->can('menus.read') || array_diff($data['menus'], array_keys($this->panel['catalog']['menus']))) {
                throw new Denied('menu_denied');
            }
            $this->meta += ['before' => $row->menu_paths === null ? null : json_decode($row->menu_paths, true, flags: JSON_THROW_ON_ERROR), 'after' => $data['menus']];
            PanelStore::roleMenus($this->ctx->panel, $row->id, $data['menus']);
            $this->roleQuery()->where('id', $row->id)->update(['menu_paths' => json_encode($data['menus'], JSON_THROW_ON_ERROR)]);

            return;
        }
        if (! $this->can('permissions.read')) {
            throw new Denied('missing_permission');
        }
        $keys = [];
        foreach ($data['permissions'] as $key) {
            if (! in_array($key, $this->ordinary, true) || ! isset($this->panel['permissions'][$key])) {
                throw new Denied('delegation_denied');
            }
            $keys[] = $this->ctx->panel.'.'.$key;
        }
        $this->meta += ['before' => array_values(array_diff($this->roleKeys($row->id), $this->logKeys())), 'after' => $keys];
        DB::table('vma_role_permissions')->where('role_id', $row->id)->whereNotIn('permission', $this->logKeys())->delete();
        foreach ($keys as $key) {
            DB::table('vma_role_permissions')->insert(['role_id' => $row->id, 'permission' => $key]);
        }
    }

    private function settings(string $resource, array $data): void
    {
        $item = $this->panel['catalog'][$resource][$data['id']] ?? null;
        if (! $item || ($resource === 'permissions' && ($item['reserved'] || (! $this->superAdmin && ! in_array($data['id'], $this->ordinary, true))))) {
            throw new Denied('unmanaged_definition');
        }
        if ($this->remote !== null && $resource === 'permissions' && ! preg_match('/^permission\.[a-zA-Z][a-zA-Z0-9_-]*$/D', $data['label'])) {
            throw new Denied('invalid_fields', 422);
        }
        if ($resource === 'menus' && $data['id'] === '_/access/menus' && ! $data['active']) {
            throw new Denied('unmanaged_definition');
        }
        $this->meta['before'] = $item;
        $this->meta['after'] = ['label' => $data['label'], 'active' => $data['active'], 'position' => $data['position'] ?? 0];
        if (isset($data['order'])) {
            $siblings = array_keys(array_filter($this->panel['catalog']['menus'], fn ($m) => $m['group'] === $item['group']));
            if (array_diff($data['order'], $siblings) || array_diff($siblings, $data['order']) || ($data['order'][$data['position']] ?? null) !== $data['id']) {
                throw new Denied('invalid_fields', 422);
            }
            $this->meta['before']['order'] = $siblings;
            foreach ($data['order'] as $position => $code) {
                if ($this->remote !== null) {
                    Models\Menu::query()->toBase()->where(['panel_id' => $this->remote, 'code' => $code])->update(['position' => $position, 'customized' => true]);
                } else {
                    $menu = $this->panel['catalog']['menus'][$code];
                    DB::table('vma_settings')->updateOrInsert(['scope' => $this->scope, 'resource' => 'menus', 'item' => $code],
                        ['position' => $position, 'label' => $menu['label'], 'active' => $menu['active']]);
                }
            }
        }
        if ($this->remote !== null) {
            $query = DB::table('vma_'.$resource)->where(['panel_id' => $this->remote, 'code' => $data['id']]);
            if (! $query->exists()) {
                throw new Denied('unmanaged_definition');
            }
            $query->update($this->meta['after'] + ['customized' => true]);
            if (isset($data['order'])) {
                $this->meta['after']['order'] = $data['order'];
            }

            return;
        }
        DB::table('vma_settings')->updateOrInsert(['scope' => $this->scope, 'resource' => $resource, 'item' => $data['id']], $this->meta['after']);
        if (isset($data['order'])) {
            $this->meta['after']['order'] = $data['order'];
        }
    }
}
