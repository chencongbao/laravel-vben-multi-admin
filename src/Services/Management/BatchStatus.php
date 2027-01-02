<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\AccountTokens;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\ActivityLog;

final class BatchStatus
{
    public function __construct(private readonly ManagementAccess $access) {}

    public function batchStatus(string $resource, array $data): void
    {
        $ids = $data['ids'];
        sort($ids, SORT_NUMERIC);
        $this->access->meta['count'] = count($ids);
        $this->access->meta['selection_digest'] = hash('sha256', implode(',', $ids));
        $users = $resource === 'users';
        $pending = [];

        if ($users) {
            $members = $this->access->directory->members($this->access->ctx)->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($members->count() !== count($ids) || $members->contains(fn ($member) => ! $this->access->editable($member))) {
                throw new Denied('member_protected');
            }
            $assigned = $this->access->roleQuery()->join('vma_user_roles', 'role_id', '=', 'vma_roles.id')->whereIn('account', array_map('strval', $ids))->distinct()->pluck('role_id');
            $this->access->lockedRoles($assigned->all());
        } else {
            $roles = $this->access->lockedRoles($ids);
        }
        foreach ($ids as $id) {
            $row = $users ? $members->get($id) : (new Models\Management\Role)->newFromBuilder((array) $roles->get($id));
            if ((bool) $row->getAttribute('active') !== $data['active']) {
                $pending[] = $row;
            }
        }
        $active = $data['active'];
        $field = $users ? 'status' : 'active';
        foreach ($pending as $row) {
            if ($users) {
                $this->access->directory->updateMember($this->access->ctx, $row, $row->getAttribute('label'), $active);
                if (! $active) {
                    AccountTokens::query($row)->delete();
                }
            } else {
                $row->forceFill(['active' => $active])->saveOrFail();
            }
            ActivityLog::action('manage/'.$resource.'/batch_'.($active ? 'enable' : 'disable'))
                ->subject($row)->before([$field => ! $active])->after([$field => $active])->remark($data['reason'])->save();
        }
    }
}
