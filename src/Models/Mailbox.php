<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models;

use Illuminate\Database\Eloquent\Model;

final class Mailbox extends Model
{
    protected $table = 'vma_mailboxes';

    public $timestamps = false;

    public const AUDIT_FIELDS = [];
}
