<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AccountDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ManagementAccess
{
    public array $meta;

    public function __construct(
        public readonly Context $ctx,
        public readonly array $panel,
        public readonly ?AccountDirectory $directory,
        public readonly bool $superAdmin,
        public readonly array $ordinary,
        public readonly string $scope,
        public readonly string $version,
        public readonly ?string $remote,
        array &$details,
    ) {
        $this->meta = &$details;
    }

    public function can(string $key): bool
    {
        return in_array($this->ctx->panel.'.manage.'.$key, $this->ctx->permissions, true);
    }

    public function roleQuery(): Builder
    {
        return Models\Management\Role::query()->forContext($this->ctx)->toBase();
    }

    private function retiredGrants(): array
    {
        return array_map(fn (string $key) => $this->ctx->panel.'.manage.'.$key, ['dictionary.read', 'dictionary.create', 'dictionary.edit', 'login_logs.read', 'operation_logs.read']);
    }

    public function roleKeys(int $id): array
    {
        return DB::table('vma_role_permissions')->whereNotIn('permission', $this->retiredGrants())->where('role_id', $id)->orderBy('permission')->pluck('permission')->all();
    }

    public function assigned(int $id): array
    {
        return $this->roleQuery()->join('vma_role_users', 'role_id', '=', 'vma_roles.id')
            ->where('account', (string) $id)->orderBy('role_id')->pluck('role_id')->map(fn ($v) => (int) $v)->all();
    }

    public function manageable(object $role, array $keys, bool $owned): bool
    {
        if (($this->ctx->panel === 'admin' && $role->code === Models\Management\Role::SUPER_ADMIN) || ! $role->managed || $role->subject !== $this->ctx->subject || $role->panel !== $this->ctx->panel) {
            return false;
        }
        if ($owned) {
            return false;
        }

        return ! array_diff($keys, $this->superAdmin ? $this->logKeys() : [], array_map(fn ($key) => $this->ctx->panel.'.'.$key, $this->ordinary));
    }

    /** @return array{Collection,Collection} */
    public function roleFacts(Collection $rows): array
    {
        $ids = $rows->pluck('id');
        $owned = Models\Management\AccountRole::query()->where('account', $this->ctx->account)->whereIn('role_id', $ids)->pluck('role_id')->flip();
        $permissions = DB::table('vma_role_permissions')->whereNotIn('permission', $this->retiredGrants())->whereIn('role_id', $ids)->orderBy('permission')->get(['role_id', 'permission'])->groupBy('role_id')->map(fn ($group) => $group->pluck('permission')->all());

        return [$owned, $permissions];
    }

    // 写入前按编号顺序加锁，整组通过后才允许修改，不复用列表的授权结果。
    public function lockedRoles(array $ids): Collection
    {
        $ids = array_unique($ids);
        if (! $ids) {
            return collect();
        }
        $rows = $this->roleQuery()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($rows->count() !== count($ids)) {
            throw new Denied('role_protected');
        }
        [$owned,$permissions] = $this->roleFacts($rows);
        foreach ($rows as $row) {
            if (! $this->manageable($row, $permissions->get($row->id, []), $owned->has($row->id))) {
                throw new Denied('role_protected');
            }
        }

        return $rows;
    }

    public function role(int $id): object
    {
        return $this->lockedRoles([$id])->get($id);
    }

    public function logKeys(): array
    {
        return array_map(fn ($key) => 'admin.'.$key, array_keys(Catalog::logGrants($this->panel['log_sources'] ?? [])));
    }

    public function editable(object $row): bool
    {
        return isset($row->protected) && ! $row->protected && (string) $row->id !== $this->ctx->account;
    }
}
