<?php

namespace App\Modules\Appointments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppointmentUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'starts_at' => ['sometimes', 'required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:600'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')],
            'service_ids' => ['sometimes', 'array'],
            'service_ids.*' => [Rule::exists('services', 'id')],
            'employee_ids' => ['sometimes', 'array', 'min:1'],
            'employee_ids.*' => [Rule::exists('employees', 'id')],
            'transport_required' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'transport' => ['nullable', 'array'],
            'transport.driver_id' => ['nullable', Rule::exists('drivers', 'id')],
            'transport.vehicle_id' => ['nullable', Rule::exists('vehicles', 'id')],
            'transport.pickup_at' => ['nullable', 'date'],
            'transport.travel_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'transport.wait_policy' => ['nullable', Rule::in(['wait', 'drop_off'])],
            'transport.return_required' => ['nullable', 'boolean'],
            'transport.return_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'override' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
