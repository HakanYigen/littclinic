<?php

namespace App\Modules\Patients\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PatientConsentStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'consent_type' => ['required', Rule::in(['kvkk', 'sms', 'whatsapp', 'data_sharing'])],
            'status' => ['required', Rule::in(['granted', 'revoked'])],
            'source' => ['nullable', Rule::in(['staff', 'form', 'paper', 'web'])],
            'policy_version' => ['nullable', 'string', 'max:40'],
            'evidence' => ['nullable', 'array'],
        ];
    }
}
