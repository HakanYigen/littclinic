<?php

namespace App\Modules\Appointments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:600'],
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => [Rule::exists('employees', 'id')],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ];
    }
}
