<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management;

use Illuminate\Support\Facades\DB;
use LogicException;

final class Catalog
{
    public const OPERATIONS = [
        'settings' => ['read', 'edit'],
        'dictionary' => ['read', 'create', 'edit'],
        'users' => ['read', 'create', 'edit', 'assign'],
        'roles' => ['read', 'create', 'edit', 'grant', 'menus'],
        'permissions' => ['read', 'edit'],
        'menus' => ['read', 'edit'],
    ];

    public static function definitions(): array
    {
        $out = ['manage.brand.read' => '查看后台品牌', 'manage.brand.edit' => '修改后台品牌', 'manage.smtp.read' => '查看邮件设置', 'manage.smtp.edit' => '配置邮件服务', 'manage.smtp.test' => '发送测试邮件', 'manage.users.invite' => '邀请用户绑定邮箱', 'manage.devices.read' => '查看主体设备', 'manage.devices.revoke' => '撤销成员会话',
            'manage.login_logs.read' => '登录日志', 'manage.operation_logs.read' => '操作日志'];
        foreach (self::OPERATIONS as $resource => $ops) {
            foreach ($ops as $op) {
                $out["manage.$resource.$op"] = "$resource.$op";
            }
        }

        return $out;
    }

    public static function validate(array $p, array $permissions): void
    {
        $ordinary = $p['delegable'] ?? [];
        if (! is_array($ordinary) || ! array_is_list($ordinary)) {
            throw new LogicException('Invalid delegation rules');
        }
        foreach ($ordinary as $key) {
            if (! is_string($key) || str_starts_with($key, 'manage.') || ! isset($permissions[$key])) {
                throw new LogicException('Invalid delegation key');
            }
        }
        foreach (array_keys($permissions) as $key) {
            if (str_starts_with($key, 'manage.')) {
                throw new LogicException('Reserved permission namespace');
            }
        }
    }

    public static function scope(string $panel, string $subject): string
    {
        return hash('sha256', json_encode([$panel, $subject], JSON_THROW_ON_ERROR));
    }

    public static function revision(string $scope): int
    {
        return (int) (DB::table('vma_revisions')->where('scope', $scope)->value('revision') ?? 1);
    }

    public static function lock(string $scope): void
    {
        DB::table('vma_revisions')->insertOrIgnore(['scope' => $scope]);
        DB::table('vma_revisions')->where('scope', $scope)->lockForUpdate()->firstOrFail();
    }

    public static function resolve(array $p, string $scope): array
    {
        $settings = DB::table('vma_settings')->where('scope', $scope)->get()->keyBy(fn ($s) => $s->resource.':'.$s->item);
        $permissions = [];
        foreach ($p['permissions'] as $key => $label) {
            if (str_starts_with($key, 'manage.')) {
                continue;
            }
            $row = $settings->get('permissions:'.$key);
            $permissions[$key] = ['id' => $key, 'label' => $row->label ?? $label, 'active' => (bool) ($row->active ?? true)];
            if (! $permissions[$key]['active']) {
                unset($p['permissions'][$key]);
            }
        }
        $menus = [];
        foreach ($p['menus'] as $i => $entry) {
            $key = $entry['path'];
            $row = $settings->get('menus:'.$key);
            $menus[$key] = ['id' => $key, 'label' => $row->label ?? $entry['title'], 'permission' => $entry['permission'], 'active' => (bool) ($row->active ?? true), 'position' => (int) ($row->position ?? $i)];
        }
        uasort($menus, fn ($a, $b) => $a['position'] <=> $b['position']);
        $p['menus'] = [];
        foreach ($menus as $entry) {
            if ($entry['active']) {
                $p['menus'][] = ['title' => $entry['label'], 'permission' => $entry['permission'], 'path' => $entry['id']];
            }
        }
        $p['catalog'] = compact('permissions', 'menus');

        return $p;
    }
}
