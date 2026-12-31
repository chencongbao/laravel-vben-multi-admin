<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Management;

use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;

final class ColumnPreferences
{
    private const FIELDS = [
        'users' => ['label', 'code', 'state', 'info', 'email'],
        'roles' => ['label', 'code', 'state', 'info'],
        'permissions' => ['label', 'code', 'state', 'info'],
        'menus' => ['label', 'code', 'state', 'info'],
        'dictionary' => ['category', 'code', 'label', 'position', 'active'],
        'devices' => ['client', 'account', 'network', 'started', 'seen'],
    ];

    private static function fields(Context $ctx, array $panel, string $page, bool $superAdmin): array
    {
        if ($page === 'profile.devices') {
            return self::FIELDS['devices'];
        }
        if (preg_match('/^audit\.([a-z][a-z0-9-]*)\.(login|operation)$/D', $page, $match)) {
            if ($ctx->panel !== 'admin' || ! isset($panel['log_sources'][$match[1]]) || ! in_array("admin.$page", $ctx->permissions, true)) {
                throw new Denied('missing_permission');
            }
            $fields = ['created_at', 'loginName', 'actor', 'description', 'request', 'status', 'ip', 'duration'];
            if ($match[1] !== 'admin') {
                $fields[] = 'organization';
            }

            return $fields;
        }
        [$resource,$target] = array_pad(explode('.', $page, 2), 2, null);
        if ($target !== null && (! in_array($resource, ['menus', 'permissions'], true) || $ctx->panel !== 'admin'
            || ! isset($panel['log_sources'][$target]) || ($target !== $ctx->panel && ! $superAdmin))) {
            throw new Denied('missing_permission');
        }
        if (isset(self::FIELDS[$resource]) && in_array($ctx->panel.".manage.$resource.read", $ctx->permissions, true)) {
            return self::FIELDS[$resource];
        }
        $custom = $panel['list_columns'][$page] ?? null;
        if ($custom && in_array($ctx->panel.'.'.$custom['permission'], $ctx->permissions, true)) {
            return $custom['fields'];
        }
        throw new Denied('missing_permission');
    }

    public static function handle(Context $ctx, array $panel, array $input, array &$audit, bool $superAdmin): array
    {
        $page = $input['page_key'];
        $fields = ['id', ...self::fields($ctx, $panel, $page, $superAdmin)];
        $audit['target'] = $page;
        $owner = hash('sha256', json_encode([$ctx->panel, $ctx->subject, $ctx->account], JSON_THROW_ON_ERROR));
        $key = ['owner' => $owner, 'page_key' => $page];
        $query = Models\UserPreference::query()->toBase()->where($key);
        $write = isset($input['columns']);
        if ($write) {
            $columns = $input['columns'];
            if ($columns && (! in_array(true, array_column($columns, 'visible'), true) || array_diff(array_column($columns, 'field'), $fields))) {
                throw new Denied('invalid_fields', 422);
            }
            $audit['before'] = ['columns' => json_decode($query->value('columns') ?? '[]', true)];
            $audit['after'] = ['columns' => $columns];
            $revision = $input['revision'];
            $values = ['columns' => json_encode($columns, JSON_THROW_ON_ERROR), 'revision' => $revision + 1, 'updated_at' => now()];
            $changed = $revision === 0 ? Models\UserPreference::query()->toBase()->insertOrIgnore($key + $values)
                : $query->where('revision', $revision)->update($values);
            if ($changed !== 1) {
                throw new Denied('stale_form', 409);
            }
            $audit['revision'] = $revision + 1;
            $audit['count'] = count($columns);

            return ['columns' => $columns, 'revision' => $revision + 1];
        }
        $row = $query->first();
        $columns = $row ? json_decode($row->columns, true, flags: JSON_THROW_ON_ERROR) : [];

        return ['revision' => (int) ($row->revision ?? 0), 'columns' => array_values(array_filter($columns, fn ($column) => in_array($column['field'],$fields,true)))];
    }
}
