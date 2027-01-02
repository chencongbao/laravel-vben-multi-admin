<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Extensions;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class ActionRequest extends FormRequest
{
    public static function checked(Request $request, array $rules): ?array
    {
        $input = $request->all();
        $validator = Validator::make($input, $rules);

        return array_diff_key($input, $rules) || $validator->fails() ? null : $validator->validated();
    }
}
