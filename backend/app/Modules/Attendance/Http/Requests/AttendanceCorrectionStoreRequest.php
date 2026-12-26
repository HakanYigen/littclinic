<?php

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AttendanceCorrectionStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'clock_in_at' => ['nullable', 'date', 'required_without:clock_out_at'],
            'clock_out_at' => ['nullable', 'date', 'required_without:clock_in_at'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
