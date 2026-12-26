<?php

namespace App\Modules\Laboratory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SpecimenStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'specimen_type_id' => ['required', Rule::exists('specimen_types', 'id')],
            'lab_order_item_ids' => ['required', 'array', 'min:1'],
            'lab_order_item_ids.*' => ['integer'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
