<?php

namespace App\Modules\Laboratory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LabOrderStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'patient_id' => ['required', Rule::exists('patients', 'id')],
            'appointment_id' => ['nullable', Rule::exists('appointments', 'id')],
            'test_ids' => ['nullable', 'array'],
            'test_ids.*' => [Rule::exists('laboratory_tests', 'id')],
            'panel_ids' => ['nullable', 'array'],
            'panel_ids.*' => [Rule::exists('test_panels', 'id')],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
