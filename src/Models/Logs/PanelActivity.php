<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Logs;

use Spatie\Activitylog\Models\Activity;

/** @property string|null $ip */
final class PanelActivity extends Activity
{
    // This scope must be applied before counting, filtering, exporting or loading history.
    public function scopeVisibleToViewer($query, string $source, bool $superAdmin, bool $ownOnly)
    {
        $query->where('panel', $source);
        if ($source !== 'admin' || ($superAdmin && ! $ownOnly)) {
            return $query;
        }
        $root = fn ($q) => $q->whereRaw("COALESCE(account, '') = ?", ['1'])
            ->orWhereRaw("COALESCE(target_account, '') = ?", ['1'])
            ->orWhereRaw("LOWER(COALESCE(username, '')) = ?", ['cmsadmin'])
            ->orWhere(fn ($q) => $q->whereNotNull('details->super_admin')->where('details->super_admin', true))
            ->orWhere(fn ($q) => $q->whereNotNull('details->target_account')->where('details->target_account', '1'));

        return $superAdmin ? $query->where($root) : $query->whereNot($root);
    }

    public function getConnectionName(): string
    {
        return app('db')->getDefaultConnection();
    }

    protected $table = 'vma_events';

    public $timestamps = false;

    public function setPropertiesAttribute($value): void
    {
        $this->attributes['details'] = json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function getPropertiesAttribute()
    {
        return collect(json_decode($this->attributes['details'] ?? '{}', true));
    }
}
