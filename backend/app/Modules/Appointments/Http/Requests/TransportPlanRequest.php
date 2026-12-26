<?php

namespace App\Modules\Appointments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransportPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'driver_id' => ['required', Rule::exists('drivers', 'id')],
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')],
            'pickup_at' => ['nullable', 'date'],
            'travel_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'wait_policy' => ['nullable', Rule::in(['wait', 'drop_off'])],
            'return_required' => ['nullable', 'boolean'],
            'return_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'pickup_point' => ['nullable', 'string', 'max:2000'],
            'dropoff_point' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'override' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
