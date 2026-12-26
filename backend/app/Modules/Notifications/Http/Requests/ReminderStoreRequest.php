<?php

namespace App\Modules\Notifications\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Throwable;

class ReminderStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'max:200'],
            // Yerel tarih/saat (YYYY-MM-DDTHH:mm veya YYYY-MM-DD HH:mm), Europe/Istanbul kabul edilir.
            'remind_at' => ['required', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.exists' => 'Seçilen kullanıcı bulunamadı veya pasif durumda.',
            'remind_at.date' => 'Geçerli bir tarih ve saat seçin.',
        ];
    }

    /**
     * Hatırlatıcı yalnızca ileri bir tarih/saat için kurulabilir; böylece
     * kayıt anında hedefin ekranında beklemeden açılmaz.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('remind_at')) {
                    return;
                }

                try {
                    $remindAt = CarbonImmutable::parse(
                        (string) $this->input('remind_at'),
                        config('littclinic.timezone', 'Europe/Istanbul'),
                    );
                } catch (Throwable) {
                    return;
                }

                if ($remindAt->lessThanOrEqualTo(now())) {
                    $validator->errors()->add(
                        'remind_at',
                        'Hatırlatıcı zamanı gelecekte olmalı. Geçmiş bir tarih veya saat seçemezsiniz.',
                    );
                }
            },
        ];
    }
}
