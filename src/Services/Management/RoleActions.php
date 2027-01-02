<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\ActivityLog;
use Illuminate\Support\Facades\DB;

final class RoleActions
{
    public function __construct(private readonly ManagementAccess $access) {}

    public function roles(string $verb, array $data): void
    {
        if ($verb === 'create') {
            if (($this->access->ctx->panel === 'admin' && in_array($data['code'], [Models\Management\Role::SUPER_ADMIN, Models\Management\Role::ADMIN], true)) || $this->access->roleQuery()->where('code', $data['code'])->exists()) {
                throw new Denied('duplicate_role', 409);
            }
            $model = new Models\Management\Role;
            $model->forceFill(['panel' => $this->access->ctx->panel, 'subject' => $this->access->ctx->subject, 'code' => $data['code'], 'label' => $data['label'], 'managed' => true])->saveOrFail();
            $this->access->meta['target'] = $model->getKey();
            $this->access->meta['after'] = ['code' => $data['code'], 'label' => $data['label']];

            return;
        }
        if ($verb === 'logs') {
            $row = $this->access->roleQuery()->where('id', $data['id'])->lockForUpdate()->first();
            if (! $this->access->superAdmin || ! $row || $row->code === Models\Management\Role::SUPER_ADMIN || array_diff($data['permissions'], array_keys(Catalog::logGrants($this->access->panel['log_sources'] ?? [])))) {
                throw new Denied('log_grant_denied');
            }
            $this->access->meta['target_name'] = $row->label ?? $row->code;
            $keys = array_map(fn ($key) => 'admin.'.$key, $data['permissions']);
            $this->access->meta += ['before' => array_values(array_intersect($this->access->roleKeys($row->id), $this->access->logKeys())), 'after' => $keys];
            DB::table('vma_role_permissions')->where('role_id', $row->id)->whereIn('permission', $this->access->logKeys())->delete();
            foreach ($keys as $key) {
                RoleLinks::grant(['role_id' => $row->id, 'permission' => $key]);
            }

            return;
        }
        $row = $this->access->role($data['id']);
        $this->access->meta['target_name'] = $row->label ?? $row->code;
        if ($verb === 'edit') {
            $this->access->meta['before'] = ['label' => $row->label, 'active' => (bool) $row->active];
            $this->access->meta['after'] = ['label' => $data['label'], 'active' => $data['active']];
            $model = (new Models\Management\Role)->newFromBuilder((array) $row);
            $model->forceFill($this->access->meta['after'])->saveOrFail();
            ActivityLog::action('manage/roles/edit')
                ->subject($model)->before($this->access->meta['before'])->after($this->access->meta['after'])->remark($data['reason'])->save();

            return;
        }
        if ($verb === 'menus') {
            if (! $this->access->can('menus.read') || array_diff($data['menus'], array_keys($this->access->panel['catalog']['menus']))) {
                throw new Denied('menu_denied');
            }
            $this->access->meta += ['before' => $row->menu_paths === null ? null : json_decode($row->menu_paths, true, flags: JSON_THROW_ON_ERROR), 'after' => $data['menus']];
            PanelStore::roleMenus($this->access->ctx->panel, $row->id, $data['menus']);
            $this->access->roleQuery()->where('id', $row->id)->update(['menu_paths' => json_encode($data['menus'], JSON_THROW_ON_ERROR)]);

            return;
        }
        if (! $this->access->can('permissions.read')) {
            throw new Denied('missing_permission');
        }
        $keys = [];
        foreach ($data['permissions'] as $key) {
            if (! in_array($key, $this->access->ordinary, true) || ! isset($this->access->panel['permissions'][$key])) {
                throw new Denied('delegation_denied');
            }
            $keys[] = $this->access->ctx->panel.'.'.$key;
        }
        $this->access->meta += ['before' => array_values(array_diff($this->access->roleKeys($row->id), $this->access->logKeys())), 'after' => $keys];
        DB::table('vma_role_permissions')->where('role_id', $row->id)->whereNotIn('permission', $this->access->logKeys())->delete();
        foreach ($keys as $key) {
            RoleLinks::grant(['role_id' => $row->id, 'permission' => $key]);
        }
    }
}
