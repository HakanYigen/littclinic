<?php

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Models\EmployeeLeave;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeaveStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', Rule::exists('employees', 'id')],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'type' => ['required', Rule::in(EmployeeLeave::TYPES)],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
