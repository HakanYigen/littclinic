<?php

namespace App\Modules\Finance\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class CashClosingStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // "Bugün" iş gününe (Europe/Istanbul) göre; UTC gece yarısı civarında kaymaz.
        $today = CarbonImmutable::now(config('littclinic.timezone', 'Europe/Istanbul'))->toDateString();

        return [
            'closing_date' => ['required', 'date', 'before_or_equal:'.$today],
            'counted_cash' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
