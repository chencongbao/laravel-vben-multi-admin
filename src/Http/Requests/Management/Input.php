<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\InputContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

abstract class Input extends FormRequest
{
    abstract public function rules(): array;

    const LABEL = ['required', 'string', 'max:64', 'regex:/^[\pL\pN _.-]+$/uD'];

    const ID = ['required', 'integer:strict', 'min:1'];

    public function checked(Request $request, bool $catalog = false): array
    {
        $write = $request->isMethod('post');
        $rules = $this->rules();
        if ($catalog) {
            if (! $write) {
                $rules['id'] = ['sometimes', 'required', 'string', 'max:255'];
            }
            $rules['target_panel'] = ['sometimes', 'string', 'regex:/^[a-z][a-z0-9-]{0,47}$/D'];
        }
        if ($write) {
            $rules += ['version' => ['required', 'string', 'size:64'], 'reason' => self::LABEL];
        }

        return InputContract::validated($request, $rules);
    }
}
