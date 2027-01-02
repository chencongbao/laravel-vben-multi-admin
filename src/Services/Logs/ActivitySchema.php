<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

use BackedEnum;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models\Profile\UserPreference;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;

final class ActivitySchema
{
    private const SECRET = '/password|passwd|secret|token|credential|private.?key|api.?key|signing.?key|otp|captcha|authorization|cookie|salt|digest|pin_code|verification.?code/i';

    public static function assertOwner(Model $model, Context $ctx, int $type): void
    {
        if ($model->getConnection() !== DB::connection() || ! DB::transactionLevel() || $model->getKey() === null) {
            throw new Denied('invalid_activity_scope');
        }
        foreach ([$model->getAttributes(), $model->getRawOriginal()] as $attrs) {
            if (! $attrs) {
                continue;
            }
            $valid = isset($attrs['scope']) || (isset($attrs['subject']) && (isset($attrs['panel']) || isset($attrs['user_type'])));
            foreach (['scope' => Catalog::scope($ctx->panel, $ctx->subject), 'panel' => $ctx->panel, 'subject' => $ctx->subject, 'user_type' => $type, $model->getKeyName() => $model->getKey()] as $key => $expected) {
                if (array_key_exists($key, $attrs) && (string) $attrs[$key] !== (string) $expected) {
                    $valid = false;
                }
            }
            if (! $valid) {
                throw new Denied('invalid_activity_scope');
            }
        }
    }

    public static function note(?string $note): ?string
    {
        if (! $note) {
            return null;
        }
        if (preg_match(self::SECRET, $note) || preg_match('/密[码钥]|验证码|令牌|口令|bearer|@|[A-Za-z0-9_=-]{24,}|\d{6,}/iu', $note)) {
            return '***';
        }

        return mb_substr(preg_replace('/\pC/u', '', $note), 0, 120);
    }

    public static function snapshot(Model $model, array $old, array $new, Context $ctx): array
    {
        $config = method_exists($model, 'activityConfig') ? $model->activityConfig() : ['fields' => constant($model::class.'::AUDIT_FIELDS')];
        $fields = [];
        $blocked = array_merge($model->getHidden(), $config['sensitive'] ?? []);
        $meta = ['table' => $model->getTable(), 'name' => $config['name'] ?? $model->getTable()];
        foreach ($config['fields'] as $key => $label) {
            $field = is_int($key) ? $label : $key;
            if (! array_key_exists($field, $old) && ! array_key_exists($field, $new)) {
                continue;
            }
            if (in_array($field, $blocked, true) || preg_match(self::SECRET, $field)) {
                if (($old[$field] ?? null) !== ($new[$field] ?? null)) {
                    $meta['masked'][] = $label === $field ? 'private_field' : $label;
                }

                continue;
            }
            $fields[$field] = $label;
            $enum = $config['enums'][$field] ?? null;
            if (is_string($enum) && is_subclass_of($enum, BackedEnum::class)) {
                $map = [];
                foreach ($enum::cases() as $case) {
                    $map[$case->value] = method_exists($case, 'translationKey') ? $case->translationKey() : $case->name;
                }
                $enum = $map;
            }
            if (is_array($enum)) {
                $meta['enums'][$field] = $enum;
            }
            if ($relation = $config['relations'][$field] ?? null) {
                $ids = array_unique(array_merge((array) ($old[$field] ?? []), (array) ($new[$field] ?? [])));
                $meta['names'][$field] = self::names($model, $relation, $ids, $ctx);
            }
        }
        $meta['fields'] = $fields;
        if (isset($meta['masked'])) {
            $meta['masked'] = array_values(array_unique($meta['masked']));
        }
        $clean = static function (array $values) use ($fields, $model) {
            $out = [];
            foreach (array_intersect_key($values, $fields) as $field => $value) {
                if ($value instanceof BackedEnum) {
                    $value = $value->value;
                }
                if (is_array($value)) {
                    if (! array_is_list($value) || $model instanceof UserPreference) {
                        continue;
                    }
                    $value = array_values(array_filter($value, 'is_scalar'));
                } elseif ($value !== null && ! is_scalar($value)) {
                    continue;
                }
                if (in_array($field, ['active', 'enabled'], true) && $value !== null) {
                    $value = (bool) $value;
                }
                $out[$field] = $value;
            }

            return $out;
        };

        return ['before' => $clean($old), 'after' => $clean($new), 'model_activity' => $meta];
    }

    private static function names(Model $owner, array $definition, array $ids, Context $ctx): array
    {
        if (! $ids) {
            return [];
        }
        if (isset($definition['relation'])) {
            $relation = $owner->{$definition['relation']}();
            if (! $relation instanceof BelongsTo) {
                throw new LogicException('Expected belongsTo');
            }
            $related = $relation->getRelated();
            $key = $relation->getOwnerKeyName();
        } else {
            $related = new $definition['model'];
            $key = $related->getKeyName();
        }
        $display = $definition['display'];
        if ($related->getConnection() !== DB::connection() || preg_match(self::SECRET, $display) || in_array($display, $related->getHidden(), true)) {
            throw new Denied('invalid_activity_relation');
        }
        $query = $related->newQuery()->whereIn($key, $ids);
        $scope = ($definition['scope'] ?? 'panel') === 'scope' ? ['scope' => Catalog::scope($ctx->panel, $ctx->subject)] : ['panel' => $ctx->panel, 'subject' => $ctx->subject];
        $names = [];
        foreach ($query->where($scope)->toBase()->get([$key, $display, ...array_keys($scope)]) as $row) {
            foreach ($scope as $column => $expected) {
                if ($expected !== $row->$column) {
                    continue 2;
                }
            }
            $names[(string) $row->$key] = mb_substr((string) $row->$display, 0, 120);
        }
        if (count($names) !== count($ids)) {
            throw new Denied('invalid_activity_relation');
        }

        return $names;
    }
}
