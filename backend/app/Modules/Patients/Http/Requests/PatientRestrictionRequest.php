<?php

namespace App\Modules\Patients\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PatientRestrictionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Yetki controller'da policy ile kontrol edilir.
    }

    public function rules(): array
    {
        return [
            'is_restricted' => ['required', 'boolean'],
            'restriction_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
