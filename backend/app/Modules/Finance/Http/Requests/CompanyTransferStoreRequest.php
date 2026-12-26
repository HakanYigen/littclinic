<?php

namespace App\Modules\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyTransferStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from_company_id' => ['required', Rule::exists('companies', 'id')],
            'to_company_id' => ['required', 'different:from_company_id', Rule::exists('companies', 'id')],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
