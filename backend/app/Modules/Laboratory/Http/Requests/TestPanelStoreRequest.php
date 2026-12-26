<?php

namespace App\Modules\Laboratory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TestPanelStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'code' => ['required', 'string', 'max:60'],
            'is_active' => ['nullable', 'boolean'],
            'test_ids' => ['nullable', 'array'],
            'test_ids.*' => [Rule::exists('laboratory_tests', 'id')],
        ];
    }
}
