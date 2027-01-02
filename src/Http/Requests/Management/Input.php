<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

abstract class Input extends FormRequest
{
    abstract public function rules(): array;

    const LABEL = ['required', 'string', 'max:64', 'regex:/^[\pL\pN _.-]+$/uD'];

    const ID = ['required', 'integer:strict', 'min:1'];

    public function checked(Request $request, bool $catalog = false): array
    {
        $write = $request->isMethod('post');
        if ($request->getRealMethod() !== $request->method() || ($write && (! $request->isJson() || $request->query->count())) || (! $write && ! in_array($request->getContent(), ['', '[]', '{}'], true))) {
            throw new Denied('invalid_transport', 422);
        }
        $data = $write ? $request->json()->all() : $request->query->all();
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
        $allowed = array_filter($rules, fn ($k) => ! str_contains($k, '.'), ARRAY_FILTER_USE_KEY);
        if (array_diff_key($data, $allowed) || Validator::make($data, $rules)->fails()) {
            throw new Denied('invalid_fields', 422);
        }

        return $data;
    }
}
