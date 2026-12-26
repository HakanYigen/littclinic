<?php

namespace App\Modules\Laboratory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TestUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id' => ['nullable', Rule::exists('test_categories', 'id')],
            'code' => ['sometimes', 'required', 'string', 'max:60'],
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
            'specimen_type_ids' => ['nullable', 'array'],
            'specimen_type_ids.*' => [Rule::exists('specimen_types', 'id')],
            'preparation_instructions' => ['nullable', 'array', 'max:50'],
            'preparation_instructions.*.instruction' => ['required', 'string', 'max:2000'],
            'preparation_instructions.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
