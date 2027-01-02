<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\PanelUserDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models\Management\Role;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\MailCenter;
use Chencongbao\LaravelVbenMultiAdmin\Statistics\ListStatistics;
use Illuminate\Support\Collection;

final class ManagementLists
{
    public function __construct(private readonly ManagementAccess $access) {}

    private function roleView(object $row, array $keys, bool $owned): array
    {
        $view = ['id' => (int) $row->id, 'code' => $row->code, 'label' => $row->label ?? $row->code, 'active' => (bool) $row->active, 'editable' => $this->access->manageable($row, $keys, $owned)];
        $view['super_admin'] = $this->access->ctx->panel === 'admin' && $row->code === Role::SUPER_ADMIN && ! $row->managed;
        if ($this->access->can('menus.read')) {
            $view['menus'] = $row->menu_paths === null ? array_keys($this->access->panel['catalog']['menus']) : array_values(array_diff(json_decode($row->menu_paths, true, flags: JSON_THROW_ON_ERROR), ['_/system/dictionary', 'workspace']));
        }
        if ($this->access->can('permissions.read')) {
            $view['permissions'] = $keys;
        }

        return $view;
    }

    private function userView(object $row, array $status, Collection $roles): array
    {
        $view = ['id' => (int) $row->id, 'username' => $row->username, 'label' => $row->label, 'active' => (bool) $row->active, 'editable' => $this->access->editable($row)];
        $view['super_admin'] = Catalog::isSuperAdmin($this->access->panel, $this->access->ctx->subject, $row);
        if ($this->access->directory instanceof PanelUserDirectory && (! $row->protected || $this->access->superAdmin)) {
            $view['ip_count'] = count($row->login_white_ip ?? []);
            $view['ip_only'] = $this->access->superAdmin && ! $view['editable'];
            if ($this->access->can('users.edit') && ($view['editable'] || $view['ip_only'])) {
                $view['login_white_ip'] = $row->login_white_ip ?? [];
            }
        }
        $view += $status;
        if ($this->access->can('roles.read')) {
            $view['roles'] = $roles->pluck('role_id')->map(fn ($id) => (int) $id)->all();
            $view['role_names'] = $roles->map(fn ($role) => $role->label ?? $role->code)->values()->all();
        }

        return $view;
    }

    private function userRows(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }
        $ids = $rows->pluck('id')->map(fn ($id) => (string) $id)->all();
        $mail = MailCenter::statuses($this->access->scope, $ids);
        $roles = $this->access->can('roles.read') ? $this->access->roleQuery()->join('vma_role_users', 'role_id', '=', 'vma_roles.id')->whereIn('account', $ids)->orderBy('role_id')->get(['account', 'role_id', 'label', 'code'])->groupBy('account') : collect();

        return $rows->map(fn ($row) => $this->userView($row, $mail[$row->id], $roles->get($row->id, collect())))->all();
    }

    private function roleRows(Collection $rows, bool $choices = false): array
    {
        if ($rows->isEmpty()) {
            return [];
        }
        [$owned,$permissions] = $this->access->roleFacts($rows);
        $items = [];
        foreach ($rows as $row) {
            $keys = $permissions->get($row->id, []);
            $self = $owned->has($row->id);
            if (! $choices) {
                $items[] = $this->roleView($row, $keys, $self);
            } elseif ($this->access->manageable($row, $keys, $self)) {
                $items[] = ['value' => (int) $row->id, 'label' => $row->label ?? $row->code];
            }
        }

        return $items;
    }

    public function browse(string $resource, array $input, array $ids): array
    {
        $page = (int) ($input['page'] ?? 1);
        $q = trim($input['q'] ?? '');
        $size = (int) ($input['page_size'] ?? 20);
        $active = isset($input['active']) ? (bool) $input['active'] : null;
        $extra = [];
        if (in_array($resource, ['users', 'roles'], true)) {
            $users = $resource === 'users';
            $query = $users ? $this->access->directory->members($this->access->ctx) : $this->access->roleQuery();
            if (isset($input['id'])) {
                $query->where('id', $input['id']);
            }
            if ($active !== null) {
                $query->where($users && $this->access->directory instanceof PanelUserDirectory ? 'status' : 'active', $active);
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
                $labelField = $users && $this->access->directory instanceof PanelUserDirectory ? 'nickname' : 'label';
                $query->where(fn ($sql) => $sql->whereRaw("$field LIKE ? ESCAPE '!'", [$like])->orWhereRaw("$labelField LIKE ? ESCAPE '!'", [$like]));
            }
            if (isset($input['statistics'])) {
                $base = $users ? $query->toBase()->select([]) : $query;

                return ListStatistics::summarize($base, $resource, $input['statistics'], $this->access->meta, $users && $this->access->directory instanceof PanelUserDirectory);
            }
            $total = (clone $query)->count();
            $rows = $query->orderBy('id')->forPage($ids ? 1 : $page, $size)->get();
            $items = $users ? $this->userRows($rows) : $this->roleRows($rows);
            if ($users && $this->access->can('users.assign') && $this->access->can('roles.read')) {
                $extra['choices'] = [];
                $this->access->roleQuery()->where(['active' => true, 'managed' => true])->chunkById(250, function (Collection $rows) use (&$extra) {
                    array_push($extra['choices'], ...$this->roleRows($rows, true));
                });
            }
            if (! $users && $this->access->superAdmin && $this->access->ctx->panel === 'admin') {
                $extra['logChoices'] = [];
                foreach (Catalog::logGrants($this->access->panel['log_sources'] ?? []) as $key => $label) {
                    $extra['logChoices'][] = ['value' => $key, 'label' => $label];
                }
            }
            if (! $users && $this->access->can('roles.menus') && $this->access->can('menus.read')) {
                $extra['menuChoices'] = array_values(array_map(fn ($m) => ['group' => $m['group'], 'label' => $m['label'], 'value' => $m['id']], $this->access->panel['catalog']['menus']));
            }
            if (! $users && $this->access->can('roles.grant') && $this->access->can('permissions.read')) {
                $extra['choices'] = [];
                foreach ($this->access->ordinary as $key) {
                    if ($this->access->panel['catalog']['permissions'][$key]['active']) {
                        $extra['choices'][] = ['group' => PanelStore::group($key), 'value' => $key, 'label' => $this->access->panel['catalog']['permissions'][$key]['label']];
                    }
                }
            }
        } else {
            $items = $this->access->panel['catalog'][$resource];
            if (! $this->access->superAdmin && $resource === 'permissions') {
                $items = array_filter($items, fn ($item) => ! $item['reserved'] || in_array($this->access->ctx->panel.'.'.$item['id'], $this->access->ctx->permissions, true));
            }
            $size = max(count($items), 1);
            $items = array_filter($items, fn ($row) => (! isset($input['id']) || $row['id'] === $input['id'] || (string) ($row['record_id'] ?? '') === (string) $input['id']) && ($active === null || $active === $row['active']) && mb_stripos($row['id'].' '.$row['label'], $q) !== false);
            $total = count($items);
            $items = array_values(array_slice($items, ($page - 1) * $size, $size));
            foreach ($items as &$item) {
                $item['editable'] = ($resource === 'menus' && $item['id'] !== '_/access/menus') || ($resource === 'permissions' && ! $item['reserved'] && ($this->access->superAdmin || in_array($item['id'], $this->access->ordinary, true)));
            }
        }
        $this->access->meta += ['page' => $page, 'filter_digest' => $q !== '' ? hash('sha256', $q) : null, 'count' => count($items), 'total' => $total];

        return ['version' => $this->access->version, 'items' => $items, 'total' => $total] + $extra;
    }
}
