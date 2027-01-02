<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Extensions;

use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\InputContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

final class ActionRequest extends FormRequest
{
    public static function checked(Request $request, array $rules): array
    {
        return InputContract::validated($request, $rules);
    }
}
