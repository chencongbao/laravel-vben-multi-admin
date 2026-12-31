<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models;

use Illuminate\Database\Eloquent\Model;

final class DictionaryEntry extends Model
{
    protected $table = 'vma_dictionary';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['code', 'label', 'position', 'active'];
}
