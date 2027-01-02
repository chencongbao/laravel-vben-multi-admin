<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Profile;

use Illuminate\Database\Eloquent\Model;

final class UserPreference extends Model
{
    protected $table = 'vma_user_preferences';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['columns'];

    public static function columnChanges(array $old, array $new, callable $translate): array
    {
        $index = static function (array $items) {
            $out = [];
            foreach ($items as $i => $item) {
                $out[$item['field']] = ['rank' => $i + 1, 'visible' => $item['visible'], 'width' => $item['width'] ?? null];
            }

            return $out;
        };
        $left = $index($old);
        $right = $index($new);
        $changes = [];
        foreach ($left + $right as $field => $options) {
            foreach (array_keys($options) as $attr) {
                $before = $left[$field][$attr] ?? null;
                $after = $right[$field][$attr] ?? null;
                if ($before === $after) {
                    continue;
                }
                $format = static fn ($v) => $v === null ? $translate('default') : match ($attr) {
                    'visible' => $translate($v ? 'show' : 'hide'),
                    'width' => $v.' px',
                    default => (string) $v,
                };
                $changes[] = ['field' => $translate($field === 'state' ? 'columnState' : $field).' · '.$translate($attr),
                    'before' => $format($before), 'after' => $format($after)];
            }
        }

        return $changes;
    }
}
