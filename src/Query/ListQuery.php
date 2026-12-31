<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Query;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;

final class ListQuery
{
    public const RULES = [
        'page_size' => 'sometimes|required|integer|in:10,20,50',
        'export_ids' => ['sometimes', 'required', 'string', 'max:7550', 'regex:~^[a-zA-Z0-9_./,-]+$~D'],
    ];

    public static function exportIds(array $input, bool $allowed, array &$audit): array
    {
        $size = (int) ($input['page_size'] ?? 20);
        $audit['page_size'] = $size;
        if (! isset($input['export_ids'])) {
            return [];
        }
        $audit['export'] = 'current_page';
        if (! $allowed) {
            throw new Denied('missing_permission');
        }
        $ids = explode(',', $input['export_ids']);
        if (count($ids) > $size || count(array_unique($ids)) !== count($ids) || in_array('', $ids, true)) {
            throw new Denied('invalid_fields', 422);
        }
        $audit['selection_digest'] = hash('sha256', $input['export_ids']);

        return $ids;
    }

    // The browser sends identifiers only. Recheck the authorized result before returning scalar fields.
    public static function project(array $items, array $ids, string $key, array $fields): array
    {
        $map = [];
        foreach ($items as $item) {
            $row = (array) $item;
            $map[(string) $row[$key]] = array_intersect_key($row, array_flip($fields));
        }
        $rows = [];
        foreach ($ids as $id) {
            if (! isset($map[$id])) {
                throw new Denied('stale_form', 409);
            }
            $rows[] = $map[$id];
        }

        return ['items' => $rows, 'total' => count($rows)];
    }
}
