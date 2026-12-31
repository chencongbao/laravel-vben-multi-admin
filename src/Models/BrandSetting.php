<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Models;

use Illuminate\Database\Eloquent\Model;

final class BrandSetting extends Model
{
    protected $table = 'vma_brands';

    public $timestamps = false;

    public const AUDIT_FIELDS = ['brand', 'brand_en', 'title', 'subtitle', 'title_en', 'subtitle_en', 'logo_mode', 'logo_text', 'logo_color', 'color'];
}
