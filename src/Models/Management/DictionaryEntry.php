<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Management;

use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/**
 * @property bool $active
 * @property int $position
 * @property string $label
 */
final class DictionaryEntry extends Model
{
    protected $table = 'vma_dictionary';

    public $timestamps = false;

    use LogsActivity;

    public const AUDIT_FIELDS = ['code', 'label', 'position', 'active'];
}
