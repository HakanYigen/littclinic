<?php

namespace App\Modules\Appointments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppointmentStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'patient_id' => ['required', Rule::exists('patients', 'id')],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:600'],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => [Rule::exists('services', 'id')],
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => [Rule::exists('employees', 'id')],
            'location_type' => ['nullable', Rule::in(['center', 'home'])],
            'transport_required' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'transport' => ['nullable', 'array'],
            'transport.driver_id' => ['nullable', Rule::exists('drivers', 'id')],
            'transport.vehicle_id' => ['nullable', Rule::exists('vehicles', 'id')],
            'transport.pickup_at' => ['nullable', 'date'],
            'transport.travel_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'transport.wait_policy' => ['nullable', Rule::in(['wait', 'drop_off'])],
            'transport.return_required' => ['nullable', 'boolean'],
            'transport.return_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'transport.pickup_point' => ['nullable', 'string', 'max:2000'],
            'transport.dropoff_point' => ['nullable', 'string', 'max:2000'],
            'transport.note' => ['nullable', 'string', 'max:2000'],
            'override' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:2000'],
            'confirm_restricted' => ['nullable', 'boolean'],
        ];
    }
}
