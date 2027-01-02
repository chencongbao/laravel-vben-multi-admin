<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Profile;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Statistics\ListStatistics;

final class ColumnPreferences
{
    private const FIELDS = [
        'blacklist' => ['ip', 'panel_id', 'type', 'state', 'reason', 'remark', 'operator_id', 'blocked_at', 'expires_at', 'released_at', 'released_by', 'release_reason'],
        'users' => ['label', 'code', 'state', 'info', 'ip_count', 'email'],
        'roles' => ['label', 'code', 'state', 'info'],
        'permissions' => ['label', 'code', 'state', 'info'],
        'menus' => ['label', 'code', 'state', 'info'],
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
        if ($target !== null && (! in_array($resource, ['menus', 'permissions', 'roles'], true) || $ctx->panel !== 'admin'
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
        $summary = str_starts_with($page, 'summary:');
        if ($summary || str_starts_with($page, 'stats:')) {
            $base = substr($page, $summary ? 8 : 6);
            self::fields($ctx, $panel, $base, $superAdmin);
            if (str_starts_with($base, 'roles.')) {
                $base = 'roles';
            }
            if (! preg_match('/^(users|roles|audit\.[a-z][a-z0-9-]*\.(login|operation))$/D', $base, $parts)) {
                throw new Denied('invalid_fields', 422);
            }
            $kind = $parts[2] ?? $base;
            if (! $summary) {
                ListStatistics::authorize($ctx, $kind, ['statistics' => 'detail']);
            }
            $fields = ListStatistics::fields($ctx, $kind, $summary);
            $audit['action'] = isset($input['columns']) ? 'statistics/save' : 'statistics/settings';
        } else {
            $fields = ['id', ...self::fields($ctx, $panel, $page, $superAdmin)];
        }
        $audit['target'] = $page;
        $owner = hash('sha256', json_encode([$ctx->panel, $ctx->subject, $ctx->account], JSON_THROW_ON_ERROR));
        $key = ['owner' => $owner, 'page_key' => $page];
        $query = Models\Profile\UserPreference::query()->toBase()->where($key);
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
            $changed = $revision === 0 ? Models\Profile\UserPreference::query()->toBase()->insertOrIgnore($key + $values)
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

        return ['revision' => (int) ($row->revision ?? 0), 'columns' => array_values(array_filter($columns, fn ($column) => in_array($column['field'], $fields, true)))];
    }
}
