<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AccountDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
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
        'roles/menus' => Forms\RoleMenus::class,
        'users/create' => Forms\CreateUser::class, 'users/edit' => Forms\EditUser::class,
        'users/assign' => Forms\AssignRoles::class, 'roles/create' => Forms\CreateRole::class,
        'roles/edit' => Forms\EditRole::class, 'roles/grant' => Forms\GrantPermissions::class,
        'permissions/edit' => Forms\EditPermission::class, 'menus/edit' => Forms\EditMenu::class,
    ];

    private string $scope;

    private string $version;

    private array $ordinary;

    private array $meta = [];

    public function __construct(private Context $ctx, private array $panel, private ?AccountDirectory $directory, array $rawGrants)
    {
        $this->scope = Catalog::scope($ctx->panel, $ctx->subject);
        $this->ordinary = array_values(array_filter($panel['delegable'] ?? [], fn ($key) => in_array($ctx->panel.'.'.$key, $rawGrants, true)));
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
        if (! $this->can($resource.'.read') || ! $this->can($resource.'.'.$verb)) {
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
        $form = $verb === 'read' ? Forms\Browse::class : self::FORMS[$operation];
        $data = (new $form)->checked($r);
        if ($verb === 'read') {
            if ($ops) {
                $result = $ops->browse($resource, $data);
                $this->meta['count'] = count($result['items']);
                $this->meta['page'] = $data['page'] ?? 1;
                $this->meta['filtered'] = ($data['q'] ?? '') !== '';

                return $result + ['version' => $this->version];
            }

            return $this->browse($resource, $data);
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
        $query = DB::table('vma_roles')->where(['panel' => $this->ctx->panel, 'subject' => $this->ctx->subject]);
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
        if (DB::table('vma_user_roles')->where(['role_id' => $role->id, 'account' => $this->ctx->account])->exists()) {
            return false;
        }

        return ! array_diff($this->roleKeys($role->id), array_map(fn ($key) => $this->ctx->panel.'.'.$key, $this->ordinary));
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
        $view += MailCenter::status($this->scope, (string) $row->id);
        if ($this->can('roles.read')) {
            $view['roles'] = $this->assigned($row->id);
        }

        return $view;
    }

    private function browse(string $resource, array $input): array
    {
        $page = (int) ($input['page'] ?? 1);
        $q = trim($input['q'] ?? '');
        $size = 20;
        $extra = [];
        if (in_array($resource, ['users', 'roles'], true)) {
            $users = $resource === 'users';
            $query = $users ? $this->directory->members($this->ctx) : $this->roleQuery();
            if ($q !== '') {
                $like = '%'.str_replace('_', '!_', $q).'%';
                $field = $users ? 'username' : 'code';
                $query->where(fn ($sql) => $sql->whereRaw("$field LIKE ? ESCAPE '!'", [$like])->orWhereRaw("label LIKE ? ESCAPE '!'", [$like]));
            }
            $total = (clone $query)->count();
            $items = $query->orderBy('id')->forPage($page, $size)->get()->map(fn ($row) => $users ? $this->userView($row) : $this->roleView($row))->all();
            if ($users && $this->can('users.assign') && $this->can('roles.read')) {
                $extra['choices'] = $this->roleQuery()->where(['active' => true, 'managed' => true])->orderBy('id')->limit(100)->get()
                    ->filter(fn ($r) => $this->manageable($r))->map(fn ($r) => ['value' => (int) $r->id, 'label' => $r->label ?? $r->code])->values()->all();
            }
            if (! $users && $this->can('roles.menus') && $this->can('menus.read')) {
                $extra['menuChoices'] = array_values(array_map(fn ($m) => ['label' => $m['label'], 'value' => $m['id']], $this->panel['catalog']['menus']));
            }
            if (! $users && $this->can('roles.grant') && $this->can('permissions.read')) {
                $extra['choices'] = [];
                foreach ($this->ordinary as $key) {
                    if ($this->panel['catalog']['permissions'][$key]['active']) {
                        $extra['choices'][] = ['value' => $key, 'label' => $this->panel['catalog']['permissions'][$key]['label']];
                    }
                }
            }
        } else {
            $items = array_filter($this->panel['catalog'][$resource], fn ($row) => mb_stripos($row['id'].' '.$row['label'], $q) !== false);
            $total = count($items);
            $items = array_values(array_slice($items, ($page - 1) * $size, $size));
            foreach ($items as &$item) {
                $item['editable'] = $resource === 'menus' || in_array($item['id'], $this->ordinary, true);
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
            $this->meta['after'] = ['created' => true];

            return;
        }
        $row = $this->directory->members($this->ctx)->whereKey($data['id'])->lockForUpdate()->first();
        if (! $row || ! $this->userView($row)['editable']) {
            throw new Denied('member_protected');
        }
        $current = $this->assigned($row->id);
        foreach ($current as $id) {
            $this->role($id);
        }
        if ($verb === 'edit') {
            $this->meta['before'] = ['active' => (bool) $row->active, 'label_hash' => hash('sha256', $row->label)];
            $this->meta['after'] = ['active' => $data['active'], 'label_hash' => hash('sha256', $data['label'])];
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
        DB::table('vma_user_roles')->where('account', (string) $row->id)->whereIn('role_id', $current)->delete();
        foreach ($data['roles'] as $id) {
            DB::table('vma_user_roles')->insert(['account' => (string) $row->id, 'role_id' => $id]);
        }
        $row->tokens()->delete();
    }

    private function roles(string $verb, array $data): void
    {
        if ($verb === 'create') {
            if ($this->roleQuery()->where('code', $data['code'])->exists()) {
                throw new Denied('duplicate_role', 409);
            }
            $this->meta['target'] = DB::table('vma_roles')->insertGetId(['panel' => $this->ctx->panel, 'subject' => $this->ctx->subject, 'code' => $data['code'], 'label' => $data['label'], 'managed' => true]);
            $this->meta['after'] = ['code' => $data['code']];

            return;
        }
        $row = $this->role($data['id']);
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
        $this->meta += ['before' => $this->roleKeys($row->id), 'after' => $keys];
        DB::table('vma_role_permissions')->where('role_id', $row->id)->delete();
        foreach ($keys as $key) {
            DB::table('vma_role_permissions')->insert(['role_id' => $row->id, 'permission' => $key]);
        }
    }

    private function settings(string $resource, array $data): void
    {
        $item = $this->panel['catalog'][$resource][$data['id']] ?? null;
        if (! $item || ($resource === 'permissions' && ! in_array($data['id'], $this->ordinary, true))) {
            throw new Denied('unmanaged_definition');
        }
        $this->meta['before'] = $item;
        $this->meta['after'] = ['label' => $data['label'], 'active' => $data['active'], 'position' => $data['position'] ?? 0];
        DB::table('vma_settings')->updateOrInsert(['scope' => $this->scope, 'resource' => $resource, 'item' => $data['id']], $this->meta['after']);
    }
}
