<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\Foundation\Contracts\ClientIpResolver;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\PanelUserDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\AccountTokens;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginAllowlist;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\ActivitySchema;

final class UserActions
{
    public function __construct(private readonly ManagementAccess $access) {}

    private function allowlist(object $row, array $data): void
    {
        if (! isset($data['login_white_ip'])) {
            return;
        }
        if (! $this->access->directory instanceof PanelUserDirectory) {
            if ($data['login_white_ip']) {
                throw new Denied('invalid_fields', 422);
            }

            return;
        }
        $ips = LoginAllowlist::normalize($data['login_white_ip']);
        if ((string) $row->getAttribute('id') === $this->access->ctx->account && ! LoginAllowlist::allows($ips, app(ClientIpResolver::class)->resolve()->ip)) {
            throw new Denied('invalid_fields', 422);
        }
        $this->access->directory->saveAllowlist($this->access->ctx, $row, $ips);
    }

    public function users(string $verb, array $data): void
    {
        if ($verb === 'create') {
            $row = $this->access->directory->enroll($this->access->ctx, $data['username'], $data['label'], $data['password']);
            if (! $row->wasRecentlyCreated || ! $this->access->directory->members($this->access->ctx)->whereKey($row->getKey())->exists()) {
                throw new Denied('invalid_enrollment');
            }
            $this->allowlist($row, $data);
            $this->access->meta['target'] = $row->getKey();
            $this->access->meta['after'] = ['created' => true, 'username' => $row->getAttribute('username'), 'label' => $row->getAttribute('label')];

            return;
        }
        $row = $this->access->directory->members($this->access->ctx)->whereKey($data['id'])->lockForUpdate()->first();
        if ($row && $verb === 'edit' && $this->access->superAdmin && $this->access->directory instanceof PanelUserDirectory && ($row->getAttribute('protected') || (string) $row->getAttribute('id') === $this->access->ctx->account)) {
            if (! isset($data['login_white_ip']) || $data['active'] !== $row->getAttribute('active') || $data['label'] !== $row->getAttribute('label')) {
                throw new Denied('member_protected');
            }
            $this->allowlist($row, $data);

            return;
        }
        if (! $row || ! $this->access->editable($row)) {
            throw new Denied('member_protected');
        }
        $this->access->meta['target_name'] = $row->getAttribute('username');
        $current = $this->access->assigned($row->getAttribute('id'));
        $checked = $this->access->lockedRoles(array_merge($current, $data['roles'] ?? []));
        if ($verb === 'edit') {
            $this->access->meta['before'] = ['active' => (bool) $row->getAttribute('active'), 'label' => $row->getAttribute('label')];
            $this->access->meta['after'] = ['active' => $data['active'], 'label' => $data['label']];
            $this->allowlist($row, $data);
            $this->access->directory->updateMember($this->access->ctx, $row, $data['label'], $data['active']);
            if (! $data['active']) {
                AccountTokens::query($row)->delete();
            }

            return;
        }
        if (! $this->access->can('roles.read') || ! $row->getAttribute('active')) {
            throw new Denied('assignment_denied');
        }
        foreach ($data['roles'] as $id) {
            $this->access->meta['checked_roles'][] = $id;
            $role = $checked->get($id);
            if (! $role->active) {
                throw new Denied('inactive_role');
            }
        }
        $this->access->meta += ActivitySchema::snapshot(
            new Models\Management\AccountRole, ['roles' => $current], ['roles' => $data['roles']], $this->access->ctx
        );
        Models\Management\AccountRole::query()->toBase()->where('account', (string) $row->getAttribute('id'))->whereIn('role_id', $current)->delete();
        foreach ($data['roles'] as $id) {
            Models\Management\AccountRole::query()->toBase()->insert(['account' => (string) $row->getAttribute('id'), 'role_id' => $id]);
        }
        AccountTokens::query($row)->delete();
    }
}
