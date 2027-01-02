<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

use Illuminate\Database\Eloquent\Model;

/** Only authenticated gateway transactions install an ActivityJournal. */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        foreach (['created', 'updated', 'deleted'] as $event) {
            static::$event(static function (Model $model) use ($event): void {
                $journal = ActivityJournal::current();
                if (! $journal) {
                    return;
                }
                $before = $event === 'created' ? [] : $model->getRawOriginal();
                $after = $event === 'deleted' ? [] : $model->getAttributes();
                if ($event === 'updated') {
                    $after = array_intersect_key($after, $model->getChanges());
                    $before = array_intersect_key($before, $after);
                }
                $journal->capture($model, $before, $after, $event);
            });
        }
    }

    public function activityConfig(): array
    {
        return ['fields' => static::AUDIT_FIELDS, 'enums' => defined(static::class.'::AUDIT_ENUMS') ? constant(static::class.'::AUDIT_ENUMS') : []];
    }
}
