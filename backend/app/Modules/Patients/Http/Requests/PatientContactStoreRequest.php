<?php

namespace App\Modules\Patients\Http\Requests;

use App\Modules\Patients\Models\PatientContact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PatientContactStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'relation' => ['required', Rule::in(PatientContact::RELATIONS)],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:160'],
            'sms_consent' => ['nullable', 'boolean'],
            'whatsapp_consent' => ['nullable', 'boolean'],
            'consent_source' => ['nullable', Rule::in(['staff', 'form', 'paper', 'web'])],
            'is_primary' => ['nullable', 'boolean'],
        ];
    }
}
