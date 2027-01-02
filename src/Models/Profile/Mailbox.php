<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models\Profile;

use Illuminate\Database\Eloquent\Model;

final class Mailbox extends Model
{
    protected $table = 'vma_mailboxes';

    public $timestamps = false;

    public const AUDIT_FIELDS = [];
}
