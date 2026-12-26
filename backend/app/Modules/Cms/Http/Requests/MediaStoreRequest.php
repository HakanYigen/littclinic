<?php

namespace App\Modules\Cms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MediaStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // SVG bilinçli olarak dışta: inline script taşıyabilir.
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:5120'],
            'name' => ['nullable', 'string', 'max:200'],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ];
    }
}
