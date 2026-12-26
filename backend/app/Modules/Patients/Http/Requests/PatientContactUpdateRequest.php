<?php

namespace App\Modules\Patients\Http\Requests;

use App\Modules\Patients\Models\PatientContact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PatientContactUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'relation' => ['sometimes', Rule::in(PatientContact::RELATIONS)],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'phone' => ['sometimes', 'required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:160'],
            'sms_consent' => ['sometimes', 'boolean'],
            'whatsapp_consent' => ['sometimes', 'boolean'],
            'consent_source' => ['nullable', Rule::in(['staff', 'form', 'paper', 'web'])],
        ];
    }
}
