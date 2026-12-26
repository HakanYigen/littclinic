<?php

namespace App\Modules\Cms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CmsPageUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:200'],
            'slug' => ['sometimes', 'string', 'max:160', 'regex:/^[A-Za-z0-9\-\/]+$/', Rule::unique('pages', 'slug')->ignore($this->route('page'))],
            'template' => ['sometimes', 'nullable', Rule::in(['default', 'home', 'service', 'legal'])],
            'seo' => ['sometimes', 'nullable', 'array'],
            'seo.title' => ['nullable', 'string', 'max:200'],
            'seo.description' => ['nullable', 'string', 'max:320'],
            'seo.canonical' => ['nullable', 'string', 'max:255'],
            'seo.og_image_media_id' => ['nullable', Rule::exists('media_library', 'id')],
            'sections' => ['sometimes', 'array'],
            'sections.*.type' => ['required', Rule::in(array_keys(config('cms.section_types')))],
            'sections.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'sections.*.is_visible' => ['nullable', 'boolean'],
            'sections.*.content' => ['nullable', 'array'],
            'published_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
