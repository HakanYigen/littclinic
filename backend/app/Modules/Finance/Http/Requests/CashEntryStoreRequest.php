<?php

namespace App\Modules\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Personel kasa giriş/çıkış kaydı (manuel hareket).
 * Hasta/tedarikçi/fatura bağlantısı yoktur; yalnızca yön, tutar, ödeme
 * yöntemi ve açıklama alınır.
 */
class CashEntryStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'direction' => ['required', Rule::in(['in', 'out'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'payment_method_id' => ['required', Rule::exists('payment_methods', 'id')->where('is_active', true)],
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->where('is_active', true)],
            'description' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'direction.required' => 'İşlem türü seçilmelidir.',
            'direction.in' => 'İşlem türü geçersiz.',
            'amount.required' => 'Tutar zorunludur.',
            'amount.numeric' => 'Tutar sayısal bir değer olmalıdır.',
            'amount.gt' => 'Tutar sıfırdan büyük olmalıdır.',
            'amount.max' => 'Tutar çok büyük.',
            'payment_method_id.required' => 'Ödeme yöntemi seçilmelidir.',
            'payment_method_id.exists' => 'Seçilen ödeme yöntemi bulunamadı.',
            'company_id.required' => 'Şirket seçilmelidir.',
            'company_id.integer' => 'Şirket seçimi geçersiz.',
            'company_id.exists' => 'Seçilen şirket bulunamadı veya pasif.',
            'description.required' => 'Açıklama zorunludur.',
            'description.string' => 'Açıklama metin olmalıdır.',
            'description.max' => 'Açıklama en fazla 255 karakter olabilir.',
            'notes.string' => 'Not metin olmalıdır.',
            'notes.max' => 'Not en fazla 2000 karakter olabilir.',
        ];
    }
}
