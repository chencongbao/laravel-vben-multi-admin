<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Settings;

use Illuminate\Database\Eloquent\Model;

final class MailSetting extends Model
{
    protected $table = 'vma_smtp';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['port', 'enabled'];
}
