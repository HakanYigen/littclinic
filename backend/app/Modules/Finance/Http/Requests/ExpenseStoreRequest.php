<?php

namespace App\Modules\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Kasa > Yeni Gider formu (EK ŞARTNAME Modül 3).
 * Ödeyen şirket / tedarikçi / fatura şirketi AYRI alanlardır.
 */
class ExpenseStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'expense_category_id' => ['nullable', Rule::exists('expense_categories', 'id')],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'paid_at' => ['nullable', 'date'],
            'payment_method_id' => ['required', Rule::exists('payment_methods', 'id')->where('is_active', true)],
            'paying_company_id' => ['nullable', Rule::exists('companies', 'id')],
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')],
            'invoice_issued' => ['nullable', 'boolean'],
            'invoice_company_id' => ['nullable', Rule::exists('companies', 'id')],
            'invoice_no' => ['nullable', 'string', 'max:60'],
            'invoice_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'invoice_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
